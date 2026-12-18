<?php

namespace Tests\Feature\Admin;

use App\Admin\Models\AdminUser;
use App\Core\Organizations\Models\Organization;
use App\Core\Subscriptions\Entitlements;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\OrganizationScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::create(['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $this->actingAs(AdminUser::create(['name' => 'Y', 'email' => 'y@webtymize.test', 'password' => 'cok-gizli-sifre']), 'admin');
    }

    private function url(): string
    {
        return 'http://panel.'.config('platform.domain').'/firmalar/'.$this->org->id.'/abonelik';
    }

    private function save(array $items, int $capacity = 5)
    {
        return $this->put($this->url(), ['user_capacity' => $capacity, 'storage_gb' => 2, 'items' => $items]);
    }

    public function test_abonelik_sayfasi_acilir(): void
    {
        $this->get($this->url())->assertOk()->assertSee('Proje Yönetimi')->assertSee('İnsan Kaynakları');
    }

    public function test_urun_acilir_kapasite_guncellenir(): void
    {
        $this->save([
            'projects' => ['enabled' => '1', 'starts_at' => now()->toDateString(), 'ends_at' => ''],
            'crm' => ['enabled' => '1', 'starts_at' => now()->toDateString(), 'ends_at' => now()->addYear()->toDateString()],
            'hrm' => ['enabled' => '0'],
        ], 12)->assertSessionHasNoErrors();

        $keys = app(Entitlements::class)->activeProductKeys($this->org);
        sort($keys);
        $this->assertSame(['crm', 'projects'], $keys);
        $this->assertSame(12, $this->org->fresh()->user_capacity);
    }

    public function test_urun_kapatilinca_kayit_silinmez_iptal_olur(): void
    {
        $this->save(['crm' => ['enabled' => '1', 'starts_at' => now()->toDateString()]]);
        $this->save(['crm' => ['enabled' => '0']]);

        $item = SubscriptionItem::withoutGlobalScope(OrganizationScope::class)->where('product_key', 'crm')->firstOrFail();
        $this->assertSame('cancelled', $item->status);
        $this->assertSame([], app(Entitlements::class)->activeProductKeys($this->org));
    }

    public function test_ileri_tarihli_urun_henuz_aktif_degildir(): void
    {
        $this->save(['crm' => ['enabled' => '1', 'starts_at' => now()->addWeek()->toDateString()]]);

        $this->assertSame([], app(Entitlements::class)->activeProductKeys($this->org));
    }

    public function test_tarih_dogrulamasi(): void
    {
        $this->save(['crm' => ['enabled' => '1', 'starts_at' => '']])->assertSessionHasErrors('items.crm.starts_at');
        $this->save(['crm' => ['enabled' => '1', 'starts_at' => '2027-02-01', 'ends_at' => '2027-01-01']])->assertSessionHasErrors('items.crm.ends_at');
    }
}
