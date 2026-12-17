<?php

namespace Tests\Feature\Admin;

use App\Admin\Models\AdminUser;
use App\Core\Organizations\Models\Organization;
use App\Core\Subscriptions\Entitlements;
use App\Core\Subscriptions\Models\CapacityTier;
use App\Core\Subscriptions\Models\Product;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Tenancy\OrganizationScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CapacityAndProductsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(AdminUser::create(['name' => 'Y', 'email' => 'y@webtymize.test', 'password' => 'cok-gizli-sifre']), 'admin');
    }

    private function panel(string $path): string
    {
        return 'http://panel.'.config('platform.domain').$path;
    }

    // ── Kapasite paketleri ──

    public function test_paket_eklenir_ve_listelenir(): void
    {
        $this->post($this->panel('/kapasite-paketleri'), ['min_users' => 1, 'max_users' => 5, 'monthly_price' => 500, 'yearly_price' => 5000])
            ->assertSessionHasNoErrors();

        $this->get($this->panel('/kapasite-paketleri'))->assertOk()->assertSee('Satışta');
        $this->assertDatabaseHas('capacity_tiers', ['min_users' => 1, 'max_users' => 5]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'capacity_tier.created', 'organization_id' => null]);
    }

    public function test_cakisan_aralik_ve_ters_sinir_reddedilir(): void
    {
        CapacityTier::create(['min_users' => 1, 'max_users' => 5, 'monthly_price' => 500, 'yearly_price' => 5000]);

        $this->post($this->panel('/kapasite-paketleri'), ['min_users' => 4, 'max_users' => 10, 'monthly_price' => 800, 'yearly_price' => 8000])
            ->assertSessionHasErrors('min_users');
        $this->post($this->panel('/kapasite-paketleri'), ['min_users' => 20, 'max_users' => 10, 'monthly_price' => 1, 'yearly_price' => 1])
            ->assertSessionHasErrors('max_users');

        $this->post($this->panel('/kapasite-paketleri'), ['min_users' => 6, 'max_users' => 10, 'monthly_price' => 800, 'yearly_price' => 8000])
            ->assertSessionHasNoErrors();
    }

    public function test_satistan_kaldirilan_paketin_araligi_yeniden_kullanilabilir(): void
    {
        $old = CapacityTier::create(['min_users' => 1, 'max_users' => 5, 'monthly_price' => 500, 'yearly_price' => 5000]);
        $this->post($this->panel('/kapasite-paketleri/'.$old->id.'/durum'))->assertRedirect();
        $this->assertFalse($old->fresh()->is_active);

        $this->post($this->panel('/kapasite-paketleri'), ['min_users' => 1, 'max_users' => 10, 'monthly_price' => 600, 'yearly_price' => 6000])
            ->assertSessionHasNoErrors();

        // Eski paket artık çakıştığı için satışa geri açılamaz
        $this->post($this->panel('/kapasite-paketleri/'.$old->id.'/durum'))->assertSessionHasErrors('min_users');
    }

    public function test_abonelige_paket_secilince_kapasite_ve_tutar_hesaplanir(): void
    {
        $org = Organization::create(['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 3]);
        $tier = CapacityTier::create(['min_users' => 6, 'max_users' => 10, 'monthly_price' => 800, 'yearly_price' => 8000]);

        $this->put($this->panel('/firmalar/'.$org->id.'/abonelik'), [
            'capacity_tier_id' => $tier->id,
            'billing_period' => 'yearly',
            'user_capacity' => 3,
            'items' => [
                'projects' => ['enabled' => '1', 'starts_at' => now()->toDateString()],
                'crm' => ['enabled' => '1', 'starts_at' => now()->toDateString()],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(10, $org->fresh()->user_capacity);
        $subscription = Subscription::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $org->id)->firstOrFail();
        $this->assertSame('yearly', $subscription->billing_period);
        $this->assertSame(16000.0, $subscription->estimatedPrice(2));

        $this->get($this->panel('/firmalar/'.$org->id.'/abonelik'))->assertOk()->assertSee('16.000,00 ₺');
    }

    // ── Ürün kataloğu ──

    public function test_urun_kapatilinca_hicbir_firmada_aktif_degildir(): void
    {
        $org = Organization::create(['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 3]);
        $this->put($this->panel('/firmalar/'.$org->id.'/abonelik'), [
            'user_capacity' => 3,
            'items' => ['crm' => ['enabled' => '1', 'starts_at' => now()->toDateString()]],
        ]);
        $this->assertSame(['crm'], app(Entitlements::class)->activeProductKeys($org));

        $crm = Product::where('key', 'crm')->firstOrFail();
        $this->put($this->panel('/urunler/'.$crm->id), ['name' => 'CRM Pro', 'is_active' => '0'])->assertSessionHasNoErrors();

        $this->assertSame('CRM Pro', $crm->fresh()->name);
        $this->assertSame([], app(Entitlements::class)->activeProductKeys($org));
        $this->get($this->panel('/urunler'))->assertOk()->assertSee('CRM Pro');
    }

    public function test_panel_sayfalari_giris_ister(): void
    {
        auth('admin')->logout();

        $this->get($this->panel('/kapasite-paketleri'))->assertRedirect($this->panel('/giris'));
        $this->get($this->panel('/urunler'))->assertRedirect($this->panel('/giris'));
    }
}
