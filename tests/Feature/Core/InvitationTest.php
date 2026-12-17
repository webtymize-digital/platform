<?php

namespace Tests\Feature\Core;

use App\Admin\Models\AdminUser;
use App\Core\Memberships\InvitationService;
use App\Core\Memberships\Mail\InvitationMail;
use App\Core\Memberships\Models\Invitation;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Tenancy\OrganizationScope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 5]);
    }

    private function tenant(Organization $org, string $path = ''): string
    {
        return 'http://'.$org->subdomain.'.'.config('platform.domain').$path;
    }

    /** Daveti gönderir ve e-postadaki bağlantının yolunu döndürür: /davet/<kod> */
    private function invite(Organization $org, string $email, string $role = 'owner'): string
    {
        app(InvitationService::class)->invite($org, $email, $role);

        $mail = Mail::sent(InvitationMail::class)->last();

        return parse_url($mail->url, PHP_URL_PATH);
    }

    private function invitations()
    {
        return Invitation::withoutGlobalScope(OrganizationScope::class);
    }

    // ── Panel ──

    public function test_panelden_firma_acilinca_sahibe_davet_gider(): void
    {
        $admin = AdminUser::create(['name' => 'Y', 'email' => 'y@webtymize.test', 'password' => 'cok-gizli-sifre']);

        $this->actingAs($admin, 'admin')->post('http://panel.'.config('platform.domain').'/firmalar', [
            'name' => 'Yeni', 'subdomain' => 'yeni', 'user_capacity' => 5, 'status' => 'active', 'owner_email' => 'Sahip@Yeni.com',
        ])->assertSessionHasNoErrors();

        Mail::assertSent(InvitationMail::class, fn ($m) => $m->hasTo('sahip@yeni.com') && str_contains($m->url, 'yeni.'.config('platform.domain')));

        $invitation = $this->invitations()->where('email', 'sahip@yeni.com')->firstOrFail();
        $this->assertSame('owner', $invitation->role);
        $this->assertSame($admin->id, $invitation->invited_by_admin_id);

        // Veritabanında kodun kendisi değil yalnızca özeti durur
        $token = basename(parse_url(Mail::sent(InvitationMail::class)->last()->url, PHP_URL_PATH));
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertNotSame($token, $invitation->token_hash);
    }

    // ── Kabul ──

    public function test_yeni_kullanici_daveti_kabul_eder_ve_sahip_olarak_girer(): void
    {
        $path = $this->invite($this->a, 'yeni@test.com');

        $this->get($this->tenant($this->a, $path))->assertOk()->assertSee('Firma A')->assertSee('Sahip');

        $this->post($this->tenant($this->a, $path), [
            'name' => 'Yeni Sahip', 'password' => 'guclu-bir-sifre', 'password_confirmation' => 'guclu-bir-sifre',
        ])->assertRedirect($this->tenant($this->a));

        $user = User::where('email', 'yeni@test.com')->firstOrFail();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotNull($user->email_verified_at);

        $membership = Membership::withoutGlobalScope(OrganizationScope::class)->where('user_id', $user->id)->firstOrFail();
        $this->assertSame($this->a->id, $membership->organization_id);
        $this->assertSame('owner', $membership->role);
        $this->assertNotNull($this->invitations()->first()->accepted_at);
    }

    public function test_davet_bir_kez_kullanilabilir(): void
    {
        $path = $this->invite($this->a, 'yeni@test.com');
        $this->post($this->tenant($this->a, $path), ['name' => 'X', 'password' => 'guclu-bir-sifre', 'password_confirmation' => 'guclu-bir-sifre']);

        $this->get($this->tenant($this->a, $path))->assertStatus(410)->assertSee('geçersiz');
    }

    public function test_suresi_dolan_davet_gecersizdir(): void
    {
        $path = $this->invite($this->a, 'yeni@test.com');
        $this->invitations()->update(['expires_at' => now()->subMinute()]);

        $this->get($this->tenant($this->a, $path))->assertStatus(410);
        $this->post($this->tenant($this->a, $path), ['name' => 'X', 'password' => 'guclu-bir-sifre', 'password_confirmation' => 'guclu-bir-sifre'])
            ->assertStatus(410);

        $this->assertFalse(User::where('email', 'yeni@test.com')->exists());
    }

    public function test_a_firmasinin_daveti_b_firmasinin_adresinde_calismaz(): void
    {
        $path = $this->invite($this->a, 'yeni@test.com');

        $this->get($this->tenant($this->b, $path))->assertStatus(410);
        $this->post($this->tenant($this->b, $path), ['name' => 'X', 'password' => 'guclu-bir-sifre', 'password_confirmation' => 'guclu-bir-sifre'])
            ->assertStatus(410);

        $this->assertFalse(User::where('email', 'yeni@test.com')->exists());
        $this->assertNull($this->invitations()->first()->accepted_at);
    }

    public function test_hesabi_olan_kullanici_mevcut_sifresiyle_kabul_eder(): void
    {
        $user = User::create(['name' => 'Var Olan', 'email' => 'var@test.com', 'password' => 'eski-sifresi-1']);
        $path = $this->invite($this->a, 'var@test.com', 'admin');

        $this->get($this->tenant($this->a, $path))->assertOk()->assertSee('mevcut şifrenizi');

        // Yanlış şifreyle hesap devralınamaz
        $this->post($this->tenant($this->a, $path), ['password' => 'yanlis'])->assertSessionHasErrors('password');
        $this->assertGuest('web');

        $this->post($this->tenant($this->a, $path), ['password' => 'eski-sifresi-1'])->assertRedirect($this->tenant($this->a));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('admin', Membership::withoutGlobalScope(OrganizationScope::class)->where('user_id', $user->id)->value('role'));
    }

    public function test_sifre_tekrari_eslesmezse_hesap_acilmaz(): void
    {
        $path = $this->invite($this->a, 'yeni@test.com');

        $this->post($this->tenant($this->a, $path), ['name' => 'X', 'password' => 'guclu-bir-sifre', 'password_confirmation' => 'baska-bir-sifre'])
            ->assertSessionHasErrors('password');

        $this->assertFalse(User::where('email', 'yeni@test.com')->exists());
    }

    public function test_yeniden_gonderince_eski_baglanti_gecersiz_olur(): void
    {
        $oldPath = $this->invite($this->a, 'yeni@test.com');
        $newPath = $this->invite($this->a, 'yeni@test.com'); // aynı adrese tekrar: aynı davet, yeni kod

        $this->assertSame(1, $this->invitations()->count());
        $this->get($this->tenant($this->a, $oldPath))->assertStatus(410);
        $this->get($this->tenant($this->a, $newPath))->assertOk();
    }

    public function test_panelden_yeniden_gonderme(): void
    {
        $admin = AdminUser::create(['name' => 'Y', 'email' => 'y@webtymize.test', 'password' => 'cok-gizli-sifre']);
        $oldPath = $this->invite($this->a, 'yeni@test.com');
        $invitation = $this->invitations()->first();

        $this->actingAs($admin, 'admin')
            ->post('http://panel.'.config('platform.domain').'/firmalar/'.$this->a->id.'/davetler/'.$invitation->id.'/yeniden-gonder')
            ->assertSessionHas('status');

        Mail::assertSent(InvitationMail::class, 2);
        $this->get($this->tenant($this->a, $oldPath))->assertStatus(410);

        // Başka firmanın davetini o firmanın adresi üzerinden yeniden göndermek mümkün değil
        $this->post('http://panel.'.config('platform.domain').'/firmalar/'.$this->b->id.'/davetler/'.$invitation->id.'/yeniden-gonder')
            ->assertNotFound();
    }
}
