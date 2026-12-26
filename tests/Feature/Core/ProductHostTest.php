<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Hrm\Models\HrmSetting;
use Tests\TestCase;

/** Ürün adresleri: hrm.<domain> şirketin kendi firmasının İK ürününe doğrudan açılır; diğer firmalar etkilenmez. */
class ProductHostTest extends TestCase
{
    use RefreshDatabase;

    private Organization $own;
    private Organization $other;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['platform.own_organization' => 'kendimiz']);

        $this->own = Organization::create(['name' => 'Kendimiz AŞ', 'subdomain' => 'kendimiz', 'user_capacity' => 10]);
        $this->other = Organization::create(['name' => 'Müşteri Ltd', 'subdomain' => 'musteri', 'user_capacity' => 10]);

        foreach ([$this->own, $this->other] as $org) {
            app(CurrentOrganization::class)->clear();
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'hrm', 'starts_at' => now()->subDay()->toDateString()]);
            app(CurrentOrganization::class)->set($org);
            HrmSetting::create(['modules' => ['personel' => true], 'features' => []]);
        }
        app(CurrentOrganization::class)->clear();

        foreach (['sahip' => $this->own, 'erisimsiz' => $this->own, 'musteri' => $this->other] as $key => $org) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $key === 'erisimsiz' ? 'member' : 'owner'])->fresh();
            if ($key !== 'erisimsiz') {
                ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => 'manager']);
            }
        }
    }

    private function url(string $sub, string $path = '/'): string
    {
        return 'http://'.$sub.'.'.config('platform.domain').$path;
    }

    private function as(string $key)
    {
        return $this->actingAs($this->u[$key], 'web')->withSession([LoginController::SESSION_KEY => $this->m[$key]->organization_id]);
    }

    public function test_urun_adresi_kendi_firmamizin_giris_sayfasini_acar(): void
    {
        $this->get($this->url('hrm', '/giris'))->assertOk()->assertSee('Kendimiz AŞ')->assertSee('HRM')->assertDontSee('Müşteri Ltd');
    }

    public function test_urun_adresinde_erisimi_olan_dogrudan_urune_girer(): void
    {
        $this->as('sahip')->get($this->url('hrm'))->assertRedirect($this->url('hrm', '/ik'));
    }

    public function test_urun_sayfasi_urun_adresinde_acilir_ve_baglantilar_adreste_kalir(): void
    {
        $this->as('sahip')->get($this->url('hrm', '/ik'))->assertOk()->assertSee('//hrm.'.config('platform.domain'), false);
    }

    public function test_urun_adresinde_giris_yapinca_urune_gidilir(): void
    {
        User::whereKey($this->u['sahip']->id)->update(['password' => bcrypt('Gizli-123')]);

        $this->post($this->url('hrm', '/giris'), ['email' => 'sahip@test.com', 'password' => 'Gizli-123'])
            ->assertRedirect(rtrim($this->url('hrm'), '/'));
    }

    public function test_urune_erisimi_olmayan_urun_ana_sayfasini_gorur_yonlendirilmez(): void
    {
        $this->as('erisimsiz')->get($this->url('hrm'))->assertOk()->assertSee('Bu ürüne erişiminiz yok');
    }

    public function test_urun_adresi_baska_urunu_olmayan_firmada_ana_sayfaya_duser(): void
    {
        // crm adresi: firmanın crm aboneliği yok → yönlendirme yok, normal ana sayfa
        $this->as('sahip')->get($this->url('crm'))->assertOk();
    }

    public function test_urun_adresinde_abonelik_ve_odeme_menusu_gizlenir_firma_adresinde_gorunur(): void
    {
        $this->as('sahip')->get($this->url('hrm', '/ik'))->assertOk()->assertDontSee('Abonelik')->assertDontSee('Ödeme');
        $this->as('sahip')->get($this->url('kendimiz', '/kullanicilar'))->assertOk()->assertSee('Abonelik')->assertSee('Ödeme');
    }

    public function test_normal_firma_adresi_etkilenmez(): void
    {
        $this->as('musteri')->get($this->url('musteri'))->assertOk()->assertSee('Müşteri Ltd');
        $this->as('sahip')->get($this->url('kendimiz'))->assertOk();   // kendi firma adresimiz de eskisi gibi çalışır
    }

    public function test_baska_firmanin_kullanicisi_urun_adresinden_icerik_goremez(): void
    {
        $r = $this->as('musteri')->get($this->url('hrm', '/ik'));
        $this->assertNotSame(200, $r->getStatusCode());
    }

    public function test_sahip_firma_tanimli_degilse_urun_adresi_404_verir(): void
    {
        config(['platform.own_organization' => 'yokboyle']);

        $this->get($this->url('hrm', '/giris'))->assertNotFound();
    }

    public function test_tanimsiz_adres_404_verir_urun_adresleri_listeyle_sinirlidir(): void
    {
        $this->get($this->url('hr', '/giris'))->assertNotFound();
        $this->get($this->url('x.hrm', '/giris'))->assertNotFound();
    }
}
