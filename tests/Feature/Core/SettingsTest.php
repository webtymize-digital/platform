<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 5]);

        foreach ([['sahip', 'owner'], ['yonetici', 'admin'], ['uye', 'member']] as [$key, $role]) {
            $this->u[$key] = User::create(['name' => ucfirst($key), 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $this->a->id, 'user_id' => $this->u[$key]->id, 'role' => $role]);
        }
    }

    private function url(string $sub, string $path): string
    {
        return 'http://'.$sub.'.'.config('platform.domain').$path;
    }

    private function loginAs(string $key)
    {
        return $this->actingAs($this->u[$key], 'web')->withSession([LoginController::SESSION_KEY => $this->a->id]);
    }

    public function test_uye_ayarlari_acamaz(): void
    {
        $this->loginAs('uye')->get($this->url('firmaa', '/ayarlar'))->assertForbidden();
        $this->loginAs('uye')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'grafit'])->assertForbidden();
    }

    public function test_hazir_tema_secilir_ve_sayfaya_uygulanir(): void
    {
        $this->loginAs('yonetici')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'grafit'])->assertSessionHasNoErrors();

        $this->assertSame('grafit', $this->a->fresh()->theme['preset']);
        $this->loginAs('yonetici')->get($this->url('firmaa', '/'))->assertSee('--primary: #1F2937', false);
        $this->assertDatabaseHas('audit_logs', ['organization_id' => $this->a->id, 'action' => 'settings.updated']);
    }

    public function test_ozel_renk_kontrast_yetersizse_reddedilir(): void
    {
        $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'custom', 'primary' => '#FFFF66', 'accent' => '#F26228'])
            ->assertSessionHasErrors('primary');

        $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'custom', 'primary' => '#123456', 'accent' => '#C2410C'])
            ->assertSessionHasNoErrors();
        $this->assertSame('#123456', $this->a->fresh()->theme['primary']);
    }

    public function test_renk_yalnizca_hex_olabilir(): void
    {
        $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'custom', 'primary' => 'red;}body{display:none', 'accent' => '#C2410C'])
            ->assertSessionHasErrors('primary');
    }

    public function test_firma_adini_yalnizca_sahip_degistirir(): void
    {
        $this->loginAs('yonetici')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'webtymize', 'name' => 'Yeni Ad'])->assertForbidden();
        $this->assertSame('Firma A', $this->a->fresh()->name);

        $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'webtymize', 'name' => 'Yeni Ad'])->assertSessionHasNoErrors();
        $this->assertSame('Yeni Ad', $this->a->fresh()->name);
    }

    public function test_logo_yuklenir_ve_yalnizca_kendi_adresinden_verilir(): void
    {
        $this->loginAs('sahip')->post($this->url('firmaa', '/ayarlar/logo'), ['logo' => UploadedFile::fake()->image('logo.png', 300, 100)])
            ->assertSessionHasNoErrors();

        $path = $this->a->fresh()->logoPath();
        $this->assertSame('organizations/'.$this->a->id.'/logo.png', $path);
        Storage::disk('local')->assertExists($path);

        // Giriş sayfasında da görünür (girişsiz)
        $this->get($this->url('firmaa', '/marka/logo'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        // B'nin adresinden A'nın logosu alınamaz
        $this->get($this->url('firmab', '/marka/logo'))->assertNotFound();
    }

    public function test_svg_ve_resim_olmayan_dosya_reddedilir(): void
    {
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->loginAs('sahip')->post($this->url('firmaa', '/ayarlar/logo'), ['logo' => $svg])->assertSessionHasErrors('logo');

        $txt = UploadedFile::fake()->createWithContent('logo.png', 'bu bir resim degil');
        $this->loginAs('sahip')->post($this->url('firmaa', '/ayarlar/logo'), ['logo' => $txt])->assertSessionHasErrors('logo');

        $this->assertNull($this->a->fresh()->logoPath());
    }

    public function test_logo_kaldirilir(): void
    {
        $this->loginAs('sahip')->post($this->url('firmaa', '/ayarlar/logo'), ['logo' => UploadedFile::fake()->image('logo.png', 300, 100)]);
        $path = $this->a->fresh()->logoPath();

        $this->loginAs('sahip')->delete($this->url('firmaa', '/ayarlar/logo'))->assertRedirect();

        Storage::disk('local')->assertMissing($path);
        $this->assertNull($this->a->fresh()->logoPath());
    }

    public function test_hazir_tema_arka_plani_da_degistirir(): void
    {
        $this->loginAs('yonetici')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'okyanus'])->assertSessionHasNoErrors();

        $this->loginAs('yonetici')->get($this->url('firmaa', '/'))->assertSee('--bg: #EAF3F8', false)->assertSee('--primary: #0B3C5D', false);
    }

    public function test_ozel_arka_plan_kabul_edilir_cok_koyu_olan_reddedilir(): void
    {
        $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'custom', 'primary' => '#123456', 'accent' => '#C2410C', 'bg' => '#101010'])
            ->assertSessionHasErrors('bg');

        $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'custom', 'primary' => '#123456', 'accent' => '#C2410C', 'bg' => '#fdf6e3'])
            ->assertSessionHasNoErrors();
        $this->assertSame('#FDF6E3', $this->a->fresh()->theme['bg']);
        $this->loginAs('sahip')->get($this->url('firmaa', '/'))->assertSee('--bg: #FDF6E3', false);

        // hazır temaya dönünce özel arka plan temizlenir
        $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'orman'])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('bg', $this->a->fresh()->theme);
    }

    public function test_ust_cubukta_logo_metin_veya_ikisi_secilir(): void
    {
        $this->loginAs('sahip')->post($this->url('firmaa', '/ayarlar/logo'), ['logo' => UploadedFile::fake()->image('logo.png', 300, 100)]);
        $save = fn (string $mode) => $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'webtymize', 'brand_display' => $mode, 'brand_text' => 'Özel Başlık'])->assertSessionHasNoErrors();

        $save('both');
        $this->loginAs('sahip')->get($this->url('firmaa', '/'))->assertSee('/marka/logo', false)->assertSeeText('Özel Başlık');

        $save('text');
        $this->loginAs('sahip')->get($this->url('firmaa', '/'))->assertDontSee('/marka/logo', false)->assertSeeText('Özel Başlık');

        $save('logo');
        $this->loginAs('sahip')->get($this->url('firmaa', '/'))->assertSee('/marka/logo', false)->assertDontSeeText('Özel Başlık');
    }

    public function test_logo_yokken_logo_secenegi_metne_duser_ve_bos_metin_firma_adini_gosterir(): void
    {
        $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'webtymize', 'brand_display' => 'logo', 'brand_text' => 'Özel Başlık'])->assertSessionHasNoErrors();
        $this->loginAs('sahip')->get($this->url('firmaa', '/'))->assertSeeText('Özel Başlık');

        $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'webtymize', 'brand_display' => 'text', 'brand_text' => ''])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('brand_text', $this->a->fresh()->theme);
        $this->assertSame('Firma A', $this->a->fresh()->brandText());
    }

    public function test_gecersiz_ust_cubuk_secenegi_reddedilir(): void
    {
        $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'webtymize', 'brand_display' => 'hepsi'])->assertSessionHasErrors('brand_display');
        $this->loginAs('sahip')->put($this->url('firmaa', '/ayarlar'), ['preset' => 'webtymize', 'brand_text' => str_repeat('a', 61)])->assertSessionHasErrors('brand_text');
    }

    public function test_ayarlar_sayfasi_yeni_secenekleri_gosterir(): void
    {
        $this->loginAs('sahip')->get($this->url('firmaa', '/ayarlar'))->assertOk()
            ->assertSee('Kendi Renklerim')->assertSee('Sayfa arka planı')->assertSee('Üst Çubuk Görünümü')->assertSee('Gün Batımı');
    }
}
