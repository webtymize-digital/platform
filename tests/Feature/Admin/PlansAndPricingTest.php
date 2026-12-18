<?php

namespace Tests\Feature\Admin;

use App\Admin\Models\AdminUser;
use App\Core\Organizations\Models\Organization;
use App\Core\Subscriptions\Models\BundlePrice;
use App\Core\Subscriptions\Models\Plan;
use App\Core\Subscriptions\Models\ProductPrice;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Pricing;
use App\Core\Tenancy\OrganizationScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlansAndPricingTest extends TestCase
{
    use RefreshDatabase;

    private Plan $baslangic;
    private Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(AdminUser::create(['name' => 'Y', 'email' => 'y@webtymize.test', 'password' => 'cok-gizli-sifre']), 'admin');

        $this->baslangic = Plan::where('key', 'baslangic')->firstOrFail();
        $this->pro = Plan::where('key', 'pro')->firstOrFail();
    }

    private function panel(string $path): string
    {
        return 'http://panel.'.config('platform.domain').$path;
    }

    private function price(Plan $plan, string $product, ?float $monthly, ?float $yearly): void
    {
        ProductPrice::updateOrCreate(['plan_id' => $plan->id, 'product_key' => $product], ['monthly_price' => $monthly, 'yearly_price' => $yearly]);
    }

    // ── Paketler ──

    public function test_uc_paket_hazir_gelir(): void
    {
        $this->assertSame(
            [['Başlangıç', 5, 2048], ['Business', 10, 5120], ['Pro', 20, 15360]],
            Plan::orderBy('sort')->get()->map(fn ($p) => [$p->name, $p->max_users, $p->storage_mb])->all(),
        );
        $this->get($this->panel('/paketler'))->assertOk()->assertSee('Business')->assertSee('KDV dahil');
    }

    public function test_paket_limiti_degisince_o_paketteki_firmalar_guncellenir(): void
    {
        $org = Organization::create(['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 5, 'storage_mb' => 2048]);
        Subscription::create(['organization_id' => $org->id, 'plan_id' => $this->baslangic->id]);

        $this->put($this->panel('/paketler/'.$this->baslangic->id), ['name' => 'Başlangıç', 'max_users' => 7, 'storage_gb' => 3, 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame(7, $org->fresh()->user_capacity);
        $this->assertSame(3072, $org->fresh()->storage_mb);
    }

    // ── Fiyatlar ──

    public function test_urun_fiyatlari_matristen_kaydedilir(): void
    {
        $this->put($this->panel('/paketler/fiyatlar'), ['prices' => [
            $this->baslangic->id => ['crm' => ['monthly' => '400', 'yearly' => '4000'], 'hrm' => ['monthly' => '300', 'yearly' => '']],
        ]])->assertSessionHasNoErrors();

        $crm = ProductPrice::where('plan_id', $this->baslangic->id)->where('product_key', 'crm')->firstOrFail();
        $this->assertEquals(400, $crm->monthly_price);
        $this->assertNull(ProductPrice::where('product_key', 'hrm')->value('yearly_price'));
    }

    public function test_birlikte_alim_kombinasyonu_eklenir_guncellenir_silinir(): void
    {
        $this->post($this->panel('/paketler/birlikte-alim'), ['products' => ['hrm', 'crm']])->assertSessionHasNoErrors();
        $this->assertSame(3, BundlePrice::where('product_keys', 'crm,hrm')->count()); // her paket için bir satır

        // Aynı kombinasyon (farklı sırayla da olsa) tekrar eklenemez; tek ürün kombinasyon olamaz
        $this->post($this->panel('/paketler/birlikte-alim'), ['products' => ['crm', 'hrm']])->assertSessionHasErrors('products');
        $this->post($this->panel('/paketler/birlikte-alim'), ['products' => ['crm']])->assertSessionHasErrors('products');

        $this->put($this->panel('/paketler/birlikte-alim'), ['bundles' => ['crm,hrm' => [$this->baslangic->id => ['monthly' => '500', 'yearly' => '5000']]]])
            ->assertSessionHasNoErrors();
        $this->assertEquals(500, BundlePrice::where('product_keys', 'crm,hrm')->where('plan_id', $this->baslangic->id)->value('monthly_price'));

        $this->delete($this->panel('/paketler/birlikte-alim'), ['product_keys' => 'crm,hrm'])->assertRedirect();
        $this->assertSame(0, BundlePrice::count());
    }

    // ── Fiyat hesabı ──

    public function test_tek_urunde_urun_fiyati_odenir(): void
    {
        $this->price($this->baslangic, 'crm', 400, 4000);

        $quote = app(Pricing::class)->quote($this->baslangic, ['crm'], 'monthly');

        $this->assertSame(400.0, $quote['total']);
        $this->assertSame(0.0, $quote['discount']);
        $this->assertSame(66.67, $quote['vat']); // 400 KDV dahil → içindeki %20 KDV
    }

    public function test_birlikte_alimda_indirimli_fiyat_uygulanir(): void
    {
        $this->price($this->baslangic, 'crm', 400, 4000);
        $this->price($this->baslangic, 'hrm', 300, 3000);
        BundlePrice::create(['plan_id' => $this->baslangic->id, 'product_keys' => 'crm,hrm', 'monthly_price' => 500, 'yearly_price' => 5500]);

        $monthly = app(Pricing::class)->quote($this->baslangic, ['hrm', 'crm'], 'monthly');
        $this->assertSame(700.0, $monthly['subtotal']);
        $this->assertSame(500.0, $monthly['total']);
        $this->assertSame(200.0, $monthly['discount']);

        // Yıllık ayrı ayarlanır
        $this->assertSame(5500.0, app(Pricing::class)->quote($this->baslangic, ['crm', 'hrm'], 'yearly')['total']);
    }

    public function test_kombinasyon_fiyati_toplamdan_yuksekse_toplam_uygulanir(): void
    {
        $this->price($this->baslangic, 'crm', 400, 4000);
        $this->price($this->baslangic, 'hrm', 300, 3000);
        BundlePrice::create(['plan_id' => $this->baslangic->id, 'product_keys' => 'crm,hrm', 'monthly_price' => 900]);

        $this->assertSame(700.0, app(Pricing::class)->quote($this->baslangic, ['crm', 'hrm'], 'monthly')['total']);
    }

    public function test_uc_urun_icin_ayri_kombinasyon_ve_paket_bazinda_fiyat(): void
    {
        foreach (['crm' => 400, 'hrm' => 300, 'projects' => 350] as $key => $price) {
            $this->price($this->pro, $key, $price * 3, $price * 30);
        }
        BundlePrice::create(['plan_id' => $this->pro->id, 'product_keys' => 'crm,hrm,projects', 'monthly_price' => 2000, 'yearly_price' => 20000]);

        $quote = app(Pricing::class)->quote($this->pro, ['projects', 'crm', 'hrm'], 'monthly');
        $this->assertSame(3150.0, $quote['subtotal']);
        $this->assertSame(2000.0, $quote['total']);

        // Kombinasyon başka paket için tanımlı değil
        $this->assertFalse(app(Pricing::class)->quote($this->baslangic, ['projects', 'crm', 'hrm'], 'monthly')['complete']);
    }

    // ── Firma aboneliği ──

    public function test_firmaya_paket_secilince_kullanici_ve_depolama_limiti_gelir(): void
    {
        $org = Organization::create(['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 3]);
        $this->price($this->pro, 'crm', 1200, 12000);

        $this->put($this->panel('/firmalar/'.$org->id.'/abonelik'), [
            'plan_id' => $this->pro->id,
            'billing_period' => 'monthly',
            'items' => ['crm' => ['enabled' => '1', 'starts_at' => now()->toDateString()]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(20, $org->fresh()->user_capacity);
        $this->assertSame(15360, $org->fresh()->storage_mb);
        $this->assertSame($this->pro->id, Subscription::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $org->id)->value('plan_id'));

        $this->get($this->panel('/firmalar/'.$org->id.'/abonelik'))->assertOk()->assertSee('1.200,00 ₺');
    }

    public function test_ozel_pakette_limitler_elle_girilir(): void
    {
        $org = Organization::create(['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 3]);

        $this->put($this->panel('/firmalar/'.$org->id.'/abonelik'), ['user_capacity' => 50, 'storage_gb' => 100])->assertSessionHasNoErrors();
        $this->assertSame(50, $org->fresh()->user_capacity);
        $this->assertSame(102400, $org->fresh()->storage_mb);

        $this->put($this->panel('/firmalar/'.$org->id.'/abonelik'), [])->assertSessionHasErrors(['user_capacity', 'storage_gb']);
    }
}
