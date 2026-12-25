<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Authentication\Mail\PasswordResetMail;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProfileAndPasswordTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 5]);
        $this->user = User::create(['name' => 'Ayşe Yılmaz', 'email' => 'ayse@test.com', 'password' => 'eski-sifre-123']);
        Membership::create(['organization_id' => $this->a->id, 'user_id' => $this->user->id, 'role' => 'member']);
    }

    private function url(Organization $org, string $path): string
    {
        return 'http://'.$org->subdomain.'.'.config('platform.domain').$path;
    }

    private function loggedIn()
    {
        return $this->actingAs($this->user, 'web')->withSession([LoginController::SESSION_KEY => $this->a->id]);
    }

    /** Şifre sıfırlama e-postasını ister ve bağlantının yolunu döndürür. */
    private function requestReset(Organization $org): ?string
    {
        $this->post($this->url($org, '/sifremi-unuttum'), ['email' => 'ayse@test.com'])->assertSessionHas('status');

        $mail = Mail::sent(PasswordResetMail::class)->last();

        return $mail ? parse_url($mail->url, PHP_URL_PATH).'?'.parse_url($mail->url, PHP_URL_QUERY) : null;
    }

    // ── Profil ──

    public function test_profil_sayfasi_ve_ad_degistirme(): void
    {
        $this->loggedIn()->get($this->url($this->a, '/profil'))->assertOk()->assertSee('ayse@test.com');

        $this->loggedIn()->put($this->url($this->a, '/profil'), ['name' => 'Ayşe Demir'])->assertSessionHasNoErrors();
        $this->assertSame('Ayşe Demir', $this->user->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.updated', 'organization_id' => $this->a->id]);
    }

    public function test_sifre_degistirme_mevcut_sifre_ister(): void
    {
        $this->loggedIn()->put($this->url($this->a, '/profil/sifre'), [
            'current_password' => 'yanlis', 'password' => 'yeni-sifre-456', 'password_confirmation' => 'yeni-sifre-456',
        ])->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('eski-sifre-123', $this->user->fresh()->password));

        $this->loggedIn()->put($this->url($this->a, '/profil/sifre'), [
            'current_password' => 'eski-sifre-123', 'password' => 'yeni-sifre-456', 'password_confirmation' => 'yeni-sifre-456',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('yeni-sifre-456', $this->user->fresh()->password));
    }

    public function test_kisa_sifre_reddedilir(): void
    {
        $this->loggedIn()->put($this->url($this->a, '/profil/sifre'), [
            'current_password' => 'eski-sifre-123', 'password' => 'kisa', 'password_confirmation' => 'kisa',
        ])->assertSessionHasErrors('password');
    }

    public function test_giris_yapmadan_profil_acilmaz(): void
    {
        $this->get($this->url($this->a, '/profil'))->assertRedirect($this->url($this->a, '/giris'));
    }

    // ── Şifremi unuttum ──

    public function test_uyeye_firmanin_adresiyle_sifirlama_baglantisi_gider(): void
    {
        $path = $this->requestReset($this->a);

        Mail::assertSent(PasswordResetMail::class, fn ($m) => $m->hasTo('ayse@test.com') && str_contains($m->url, 'firmaa.'.config('platform.domain')));
        $this->assertStringStartsWith('/sifre-sifirla/', $path);
    }

    public function test_uye_olmayan_ve_olmayan_adres_icin_ayni_yanit_eposta_yok(): void
    {
        $this->post($this->url($this->b, '/sifremi-unuttum'), ['email' => 'ayse@test.com'])->assertSessionHas('status');
        $this->post($this->url($this->a, '/sifremi-unuttum'), ['email' => 'kimse@test.com'])->assertSessionHas('status');

        Mail::assertNothingSent();
    }

    public function test_yeni_sifre_belirlenir_ve_baglanti_tek_kullanimliktir(): void
    {
        $path = $this->requestReset($this->a);
        parse_str(parse_url($path, PHP_URL_QUERY), $query);
        $token = basename(parse_url($path, PHP_URL_PATH));

        $this->get($this->url($this->a, $path))->assertOk()->assertSee('Yeni Şifre Belirle');

        $payload = ['token' => $token, 'email' => $query['email'], 'password' => 'yepyeni-sifre-1', 'password_confirmation' => 'yepyeni-sifre-1'];
        $this->post($this->url($this->a, '/sifre-sifirla'), $payload)->assertRedirect($this->url($this->a, '/giris'));
        $this->assertTrue(Hash::check('yepyeni-sifre-1', $this->user->fresh()->password));

        // Aynı bağlantı ikinci kez çalışmaz
        $this->post($this->url($this->a, '/sifre-sifirla'), ['password' => 'baska-sifre-22', 'password_confirmation' => 'baska-sifre-22'] + $payload)
            ->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('yepyeni-sifre-1', $this->user->fresh()->password));

        // Yeni şifreyle giriş
        $this->post($this->url($this->a, '/giris'), ['email' => 'ayse@test.com', 'password' => 'yepyeni-sifre-1'])
            ->assertRedirect($this->url($this->a, ''));
    }

    public function test_baglanti_uye_olunmayan_firmanin_adresinde_kullanilamaz(): void
    {
        $path = $this->requestReset($this->a);
        $token = basename(parse_url($path, PHP_URL_PATH));

        $this->post($this->url($this->b, '/sifre-sifirla'), [
            'token' => $token, 'email' => 'ayse@test.com', 'password' => 'yepyeni-sifre-1', 'password_confirmation' => 'yepyeni-sifre-1',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('eski-sifre-123', $this->user->fresh()->password));
    }

    public function test_suresi_dolan_baglanti_calismaz(): void
    {
        $path = $this->requestReset($this->a);
        $token = basename(parse_url($path, PHP_URL_PATH));

        $this->travel(61)->minutes();

        $this->post($this->url($this->a, '/sifre-sifirla'), [
            'token' => $token, 'email' => 'ayse@test.com', 'password' => 'yepyeni-sifre-1', 'password_confirmation' => 'yepyeni-sifre-1',
        ])->assertSessionHasErrors('email');
    }

    public function test_bir_dakika_icinde_ikinci_baglanti_gonderilmez(): void
    {
        $this->requestReset($this->a);
        $this->post($this->url($this->a, '/sifremi-unuttum'), ['email' => 'ayse@test.com'])->assertSessionHas('status');

        Mail::assertSent(PasswordResetMail::class, 1);
    }
}
