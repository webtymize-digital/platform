<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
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

class MemberManagementTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    /** @var array<string, User> */
    private array $u = [];
    /** @var array<string, Membership> */
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 10]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 10]);

        // Firma A: sahip, yönetici, üye — Firma B: sahip
        foreach ([['sahip', $this->a, 'owner'], ['yonetici', $this->a, 'admin'], ['uye', $this->a, 'member'], ['bsahip', $this->b, 'owner']] as [$key, $org, $role]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role]);
        }
    }

    private function loginAs(string $key)
    {
        $org = $this->m[$key]->organization_id === $this->a->id ? $this->a : $this->b;

        return $this->actingAs($this->u[$key], 'web')->withSession([LoginController::SESSION_KEY => $org->id]);
    }

    private function a(string $path): string
    {
        return 'http://firmaa.'.config('platform.domain').$path;
    }

    private function membership(string $key): Membership
    {
        return Membership::withoutGlobalScope(OrganizationScope::class)->findOrFail($this->m[$key]->id);
    }

    // ── Görüntüleme ──

    public function test_uye_kullanici_sayfasini_goremez(): void
    {
        $this->loginAs('uye')->get($this->a('/kullanicilar'))->assertForbidden();
    }

    public function test_yonetici_yalnizca_kendi_firmasinin_uyelerini_gorur(): void
    {
        $this->loginAs('yonetici')->get($this->a('/kullanicilar'))
            ->assertOk()
            ->assertSee('sahip@test.com')->assertSee('uye@test.com')
            ->assertDontSee('bsahip@test.com');
    }

    // ── Davet ──

    public function test_yonetici_uye_davet_eder(): void
    {
        $this->loginAs('yonetici')->post($this->a('/kullanicilar/davet'), ['email' => 'Yeni@Test.com', 'role' => 'member'])
            ->assertSessionHasNoErrors();

        Mail::assertSent(InvitationMail::class, fn ($mail) => $mail->hasTo('yeni@test.com'));
        $invitation = Invitation::withoutGlobalScope(OrganizationScope::class)->where('email', 'yeni@test.com')->firstOrFail();
        $this->assertSame($this->a->id, $invitation->organization_id);
        $this->assertSame($this->u['yonetici']->id, $invitation->invited_by_user_id);
    }

    public function test_yonetici_sahip_davet_edemez_sahip_edebilir(): void
    {
        $this->loginAs('yonetici')->post($this->a('/kullanicilar/davet'), ['email' => 'x@test.com', 'role' => 'owner'])->assertForbidden();
        $this->loginAs('sahip')->post($this->a('/kullanicilar/davet'), ['email' => 'x@test.com', 'role' => 'owner'])->assertSessionHasNoErrors();
    }

    public function test_uye_davet_gonderemez(): void
    {
        $this->loginAs('uye')->post($this->a('/kullanicilar/davet'), ['email' => 'x@test.com', 'role' => 'member'])->assertForbidden();
        Mail::assertNothingSent();
    }

    public function test_zaten_uye_olan_kisi_davet_edilemez(): void
    {
        $this->loginAs('sahip')->post($this->a('/kullanicilar/davet'), ['email' => 'uye@test.com', 'role' => 'member'])
            ->assertSessionHasErrors('email');
    }

    // ── Rol ──

    public function test_yonetici_uyeyi_yonetici_yapar(): void
    {
        $this->loginAs('yonetici')->put($this->a('/kullanicilar/'.$this->m['uye']->id.'/rol'), ['role' => 'admin'])->assertRedirect();
        $this->assertSame('admin', $this->membership('uye')->role);
    }

    public function test_yonetici_sahibin_rolunu_degistiremez_ve_kimseyi_sahip_yapamaz(): void
    {
        $this->loginAs('yonetici')->put($this->a('/kullanicilar/'.$this->m['sahip']->id.'/rol'), ['role' => 'member'])->assertForbidden();
        $this->loginAs('yonetici')->put($this->a('/kullanicilar/'.$this->m['uye']->id.'/rol'), ['role' => 'owner'])->assertForbidden();

        $this->assertSame('owner', $this->membership('sahip')->role);
        $this->assertSame('member', $this->membership('uye')->role);
    }

    public function test_kimse_kendi_rolunu_degistiremez(): void
    {
        $this->loginAs('sahip')->put($this->a('/kullanicilar/'.$this->m['sahip']->id.'/rol'), ['role' => 'member'])->assertForbidden();
        $this->loginAs('yonetici')->put($this->a('/kullanicilar/'.$this->m['yonetici']->id.'/rol'), ['role' => 'owner'])->assertForbidden();
    }

    public function test_sahip_baskasini_sahip_yapabilir(): void
    {
        $this->loginAs('sahip')->put($this->a('/kullanicilar/'.$this->m['yonetici']->id.'/rol'), ['role' => 'owner'])->assertRedirect();
        $this->assertSame('owner', $this->membership('yonetici')->role);
    }

    // ── Durum ──

    public function test_yonetici_uyeyi_kapatir_ve_uye_atilir(): void
    {
        $this->loginAs('yonetici')->post($this->a('/kullanicilar/'.$this->m['uye']->id.'/durum'))->assertRedirect();
        $this->assertSame('disabled', $this->membership('uye')->status);

        $this->loginAs('uye')->get($this->a('/'))->assertRedirect($this->a('/giris'));
    }

    public function test_yonetici_sahibi_kapatamaz_kimse_kendini_kapatamaz(): void
    {
        $this->loginAs('yonetici')->post($this->a('/kullanicilar/'.$this->m['sahip']->id.'/durum'))->assertForbidden();
        $this->loginAs('sahip')->post($this->a('/kullanicilar/'.$this->m['sahip']->id.'/durum'))->assertForbidden();
        $this->assertSame('active', $this->membership('sahip')->status);
    }

    // ── İzolasyon: başka firmanın kaydı ──

    public function test_baska_firmanin_uyeligine_dokunulamaz(): void
    {
        $bId = $this->m['bsahip']->id;

        $this->loginAs('sahip')->put($this->a('/kullanicilar/'.$bId.'/rol'), ['role' => 'member'])->assertNotFound();
        $this->loginAs('sahip')->post($this->a('/kullanicilar/'.$bId.'/durum'))->assertNotFound();

        $this->assertSame('owner', $this->membership('bsahip')->role);
        $this->assertSame('active', $this->membership('bsahip')->status);
    }

    public function test_baska_firmanin_davetine_dokunulamaz(): void
    {
        app(InvitationService::class)->invite($this->b, 'bdavet@test.com', 'member');
        $bInvitation = Invitation::withoutGlobalScope(OrganizationScope::class)->where('email', 'bdavet@test.com')->firstOrFail();

        $this->loginAs('sahip')->delete($this->a('/kullanicilar/davetler/'.$bInvitation->id))->assertNotFound();
        $this->loginAs('sahip')->post($this->a('/kullanicilar/davetler/'.$bInvitation->id.'/yeniden-gonder'))->assertNotFound();

        $this->assertTrue(Invitation::withoutGlobalScope(OrganizationScope::class)->whereKey($bInvitation->id)->exists());
    }

    // ── Davet iptali ──

    public function test_davet_iptal_edilince_baglanti_calismaz(): void
    {
        app(InvitationService::class)->invite($this->a, 'iptal@test.com', 'member');
        $path = parse_url(Mail::sent(InvitationMail::class)->last()->url, PHP_URL_PATH);
        $invitation = Invitation::withoutGlobalScope(OrganizationScope::class)->where('email', 'iptal@test.com')->firstOrFail();

        $this->loginAs('yonetici')->delete($this->a('/kullanicilar/davetler/'.$invitation->id))->assertRedirect();

        $this->get($this->a($path))->assertStatus(410);
    }
}
