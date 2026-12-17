<?php

namespace Tests\Feature\Admin;

use App\Admin\Models\AdminUser;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->admin = AdminUser::create(['name' => 'Panel Yöneticisi', 'email' => 'yonetici@webtymize.test', 'password' => 'cok-gizli-sifre']);
    }

    private function panel(string $path = '/'): string
    {
        return 'http://'.config('platform.panel_subdomain').'.'.config('platform.domain').$path;
    }

    private function tenant(string $subdomain, string $path = ''): string
    {
        return 'http://'.$subdomain.'.'.config('platform.domain').$path;
    }

    // ── Giriş ──

    public function test_giris_yapmamis_kisi_panel_girisine_yonlenir(): void
    {
        $this->get($this->panel('/firmalar'))->assertRedirect($this->panel('/giris'));
    }

    public function test_yonetici_giris_yapar_ve_firmalari_gorur(): void
    {
        Organization::create(['name' => 'Deneme AŞ', 'subdomain' => 'denemeas', 'user_capacity' => 5]);

        $this->post($this->panel('/giris'), ['email' => 'yonetici@webtymize.test', 'password' => 'cok-gizli-sifre'])
            ->assertRedirect($this->panel('/firmalar'));

        $this->get($this->panel('/firmalar'))->assertOk()->assertSee('Deneme AŞ');
        $this->assertNotNull($this->admin->fresh()->last_login_at);
    }

    public function test_musteri_hesabiyla_panele_girilemez(): void
    {
        User::create(['name' => 'Müşteri', 'email' => 'musteri@test.com', 'password' => 'musteri-sifresi']);

        $this->post($this->panel('/giris'), ['email' => 'musteri@test.com', 'password' => 'musteri-sifresi'])
            ->assertSessionHasErrors(['email' => 'E-posta adresi veya şifre hatalı.']);

        $this->assertGuest('admin');
    }

    public function test_pasif_yonetici_giris_yapamaz_ve_acik_oturumu_kapanir(): void
    {
        $this->admin->update(['is_active' => false]);

        $this->post($this->panel('/giris'), ['email' => 'yonetici@webtymize.test', 'password' => 'cok-gizli-sifre'])
            ->assertSessionHasErrors('email');

        $this->actingAs($this->admin, 'admin')->get($this->panel('/firmalar'))->assertRedirect($this->panel('/giris'));
    }

    public function test_musteri_oturumu_paneli_acmaz(): void
    {
        $org = Organization::create(['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $user = User::create(['name' => 'Ayşe', 'email' => 'ayse@test.com', 'password' => 'x']);
        Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'role' => 'owner']);

        $this->actingAs($user, 'web')->get($this->panel('/firmalar'))->assertRedirect($this->panel('/giris'));
    }

    public function test_panel_oturumu_musteri_alanini_acmaz(): void
    {
        Organization::create(['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);

        $this->actingAs($this->admin, 'admin')->get($this->tenant('firmaa'))->assertRedirect($this->tenant('firmaa', '/giris'));
    }

    // ── Firma yönetimi ──

    public function test_firma_olusturulur(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post($this->panel('/firmalar'), ['name' => 'Yeni Firma', 'subdomain' => ' YeniFirma ', 'user_capacity' => 10, 'status' => 'active', 'owner_email' => 'sahip@yenifirma.com'])
            ->assertSessionHasNoErrors();

        $org = Organization::where('subdomain', 'yenifirma')->firstOrFail();
        $this->assertSame(10, $org->user_capacity);

        // Yeni firmanın adresi hemen çalışır
        $this->get($this->tenant('yenifirma', '/giris'))->assertOk()->assertSee('Yeni Firma');
    }

    public function test_yasakli_veya_kullanilan_alt_alan_adi_reddedilir(): void
    {
        Organization::create(['name' => 'Var', 'subdomain' => 'mevcut', 'user_capacity' => 5]);
        $this->actingAs($this->admin, 'admin');

        foreach (['panel', 'interview', 'mevcut', 'ab', '-tire', 'Türkçe'] as $subdomain) {
            $this->post($this->panel('/firmalar'), ['name' => 'X', 'subdomain' => $subdomain, 'user_capacity' => 5, 'status' => 'active', 'owner_email' => 'x@test.com'])
                ->assertSessionHasErrors('subdomain');
        }

        $this->assertSame(1, Organization::count());
    }

    public function test_firma_askiya_alininca_calisma_alani_kapanir(): void
    {
        $org = Organization::create(['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);

        $this->actingAs($this->admin, 'admin')
            ->put($this->panel('/firmalar/'.$org->id), ['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 5, 'status' => 'suspended'])
            ->assertSessionHasNoErrors();

        $this->get($this->tenant('firmaa', '/giris'))->assertForbidden();
    }

    public function test_firma_sayfasinda_uyeler_gorunur(): void
    {
        $org = Organization::create(['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $user = User::create(['name' => 'Ayşe Yılmaz', 'email' => 'ayse@test.com', 'password' => 'x']);
        Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'role' => 'owner']);

        $this->actingAs($this->admin, 'admin')->get($this->panel('/firmalar/'.$org->id))
            ->assertOk()->assertSee('Ayşe Yılmaz')->assertSee('Sahip');
    }
}
