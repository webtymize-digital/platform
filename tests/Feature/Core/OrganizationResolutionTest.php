<?php

namespace Tests\Feature\Core;

use App\Core\Organizations\Models\Organization;
use App\Core\Organizations\Rules\ValidSubdomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class OrganizationResolutionTest extends TestCase
{
    use RefreshDatabase;

    private function url(string $subdomain, string $path = '/'): string
    {
        return 'http://'.$subdomain.'.'.config('platform.domain').$path;
    }

    public function test_firma_kendi_alt_alan_adindan_acilir(): void
    {
        Organization::create(['name' => 'ABC Ltd', 'subdomain' => 'abc']);
        Organization::create(['name' => 'XYZ AŞ', 'subdomain' => 'xyz']);

        // Giriş sayfası firmanın kendi adıyla açılır
        $this->get($this->url('abc', '/giris'))->assertOk()->assertSee('ABC Ltd')->assertDontSee('XYZ AŞ');
        $this->get($this->url('xyz', '/giris'))->assertOk()->assertSee('XYZ AŞ')->assertDontSee('ABC Ltd');
    }

    public function test_olmayan_firma_404_doner(): void
    {
        $this->get($this->url('yokboyle', '/giris'))->assertNotFound();
    }

    public function test_askidaki_firma_403_doner(): void
    {
        Organization::create(['name' => 'Askıda', 'subdomain' => 'askida', 'status' => Organization::STATUS_SUSPENDED]);

        $this->get($this->url('askida', '/giris'))->assertForbidden();
    }

    public function test_iki_seviyeli_alt_alan_adi_kabul_edilmez(): void
    {
        Organization::create(['name' => 'ABC Ltd', 'subdomain' => 'abc']);

        $this->get($this->url('x.abc'))->assertNotFound();
    }

    public function test_panel_adresi_firma_olarak_cozumlenmez(): void
    {
        // panel.<domain> bir firma değildir: firma girişine değil, panelin kendi girişine gider
        $panel = config('platform.panel_subdomain');
        $this->get($this->url($panel))->assertRedirect($this->url($panel, '/giris'));
        $this->get($this->url($panel, '/giris'))->assertOk()->assertSee('Webtymize Yönetim Paneli');
    }

    public function test_alt_alan_adi_kurallari(): void
    {
        $valid = fn (string $s) => Validator::make(['s' => $s], ['s' => [new ValidSubdomain]])->passes();

        $this->assertTrue($valid('abc'));
        $this->assertTrue($valid('abc-firma2'));
        $this->assertFalse($valid('ab'));            // çok kısa
        $this->assertFalse($valid('-abc'));          // tireyle başlıyor
        $this->assertFalse($valid('abc-'));          // tireyle bitiyor
        $this->assertFalse($valid('a--b'));          // çift tire
        $this->assertFalse($valid('ABC'));           // büyük harf
        $this->assertFalse($valid('şirket'));        // Türkçe karakter
        $this->assertFalse($valid('panel'));         // yasaklı
        $this->assertFalse($valid('interview'));     // yasaklı
        $this->assertFalse($valid(str_repeat('a', 31))); // çok uzun
    }
}
