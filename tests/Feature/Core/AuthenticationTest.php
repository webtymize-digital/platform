<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private User $userA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa']);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab']);
        $this->userA = User::create(['name' => 'A Kullanıcısı', 'email' => 'a@test.com', 'password' => 'gizli-sifre']);
        Membership::create(['organization_id' => $this->a->id, 'user_id' => $this->userA->id, 'role' => 'owner']);
    }

    private function url(Organization $org, string $path = '/'): string
    {
        // Laravel ana sayfa adresini sondaki "/" olmadan üretir: http://abc.localhost
        return 'http://'.$org->subdomain.'.'.config('platform.domain').($path === '/' ? '' : $path);
    }

    public function test_giris_yapmamis_kullanici_giris_sayfasina_yonlenir(): void
    {
        $this->get($this->url($this->a))->assertRedirect($this->url($this->a, '/giris'));
    }

    public function test_uye_kendi_firmasina_giris_yapar(): void
    {
        $this->post($this->url($this->a, '/giris'), ['email' => 'a@test.com', 'password' => 'gizli-sifre'])
            ->assertRedirect($this->url($this->a))
            ->assertSessionHas(LoginController::SESSION_KEY, $this->a->id);

        $this->assertAuthenticatedAs($this->userA);

        $this->actingAs($this->userA)
            ->withSession([LoginController::SESSION_KEY => $this->a->id])
            ->get($this->url($this->a))
            ->assertOk()->assertSee('Firma A')->assertSee('Sahip');
    }

    public function test_uye_olmadigi_firmaya_giris_yapamaz(): void
    {
        $this->post($this->url($this->b, '/giris'), ['email' => 'a@test.com', 'password' => 'gizli-sifre'])
            ->assertSessionHasErrors(['email' => 'E-posta adresi veya şifre hatalı.']);

        $this->assertGuest();
    }

    public function test_yanlis_sifre_reddedilir(): void
    {
        $this->post($this->url($this->a, '/giris'), ['email' => 'a@test.com', 'password' => 'yanlis'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_bir_firmada_acilan_oturum_baska_firmada_gecersizdir(): void
    {
        // A'da oturum açmış kullanıcı, B'de de üye olsa bile B'nin oturumu sayılmaz
        Membership::create(['organization_id' => $this->b->id, 'user_id' => $this->userA->id, 'role' => 'member']);

        $this->actingAs($this->userA)
            ->withSession([LoginController::SESSION_KEY => $this->a->id])
            ->get($this->url($this->b))
            ->assertRedirect($this->url($this->b, '/giris'));

        $this->assertGuest();
    }

    public function test_uyeligi_kapatilan_kullanici_atilir(): void
    {
        Membership::where('user_id', $this->userA->id)->update(['status' => Membership::STATUS_DISABLED]);

        $this->actingAs($this->userA)
            ->withSession([LoginController::SESSION_KEY => $this->a->id])
            ->get($this->url($this->a))
            ->assertRedirect($this->url($this->a, '/giris'));
    }

    public function test_cok_fazla_hatali_denemede_gecici_engel(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post($this->url($this->a, '/giris'), ['email' => 'a@test.com', 'password' => 'yanlis']);
        }

        $this->post($this->url($this->a, '/giris'), ['email' => 'a@test.com', 'password' => 'gizli-sifre'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_cikis_yapilir(): void
    {
        $this->actingAs($this->userA)
            ->withSession([LoginController::SESSION_KEY => $this->a->id])
            ->post($this->url($this->a, '/cikis'))
            ->assertRedirect($this->url($this->a, '/giris'));

        $this->assertGuest();
    }
}
