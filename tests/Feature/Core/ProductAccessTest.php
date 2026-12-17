<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\EnsureProductAccess;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Entitlements;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\EnsureOrganizationMember;
use App\Core\Tenancy\OrganizationScope;
use App\Core\Tenancy\ResolveOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProductAccessTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 2]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 5]);

        // A: Proje Yönetimi ve CRM açık, İK'nın süresi dolmuş
        $this->subscribe($this->a, ['projects' => [null, null], 'crm' => [null, null], 'hrm' => [now()->subYear(), now()->subDay()]]);
        $this->subscribe($this->b, ['projects' => [null, null]]);

        foreach ([['sahip', $this->a, 'owner'], ['yonetici', $this->a, 'admin'], ['uye1', $this->a, 'member'], ['uye2', $this->a, 'member'], ['bsahip', $this->b, 'owner']] as [$key, $org, $role]) {
            $this->u[$key] = User::create(['name' => ucfirst($key), 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role]);
        }

        // Ürün sayfası koruması için deneme rotası
        Route::domain('{organization}.'.config('platform.domain'))
            ->middleware(['web', ResolveOrganization::class, 'auth:web', EnsureOrganizationMember::class, EnsureProductAccess::class.':crm'])
            ->get('/crm-deneme', fn (Request $r) => 'rol:'.$r->attributes->get('product_role'));
        Route::domain('{organization}.'.config('platform.domain'))
            ->middleware(['web', ResolveOrganization::class, 'auth:web', EnsureOrganizationMember::class, EnsureProductAccess::class.':hrm'])
            ->get('/ik-deneme', fn () => 'ik');
    }

    private function subscribe(Organization $org, array $products): void
    {
        $subscription = Subscription::create(['organization_id' => $org->id]);
        foreach ($products as $key => [$start, $end]) {
            SubscriptionItem::create([
                'organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => $key,
                'starts_at' => ($start ?? now()->subMonth())->toDateString(), 'ends_at' => $end?->toDateString(),
            ]);
        }
    }

    private function give(string $key, string $product, string $role = 'staff'): void
    {
        ProductAccess::create(['organization_id' => $this->m[$key]->organization_id, 'membership_id' => $this->m[$key]->id, 'product_key' => $product, 'role' => $role]);
    }

    private function loginAs(string $key)
    {
        return $this->actingAs($this->u[$key], 'web')->withSession([LoginController::SESSION_KEY => $this->m[$key]->organization_id]);
    }

    private function a(string $path): string
    {
        return 'http://firmaa.'.config('platform.domain').$path;
    }

    private function setAccess(string $actor, string $target, array $access)
    {
        return $this->loginAs($actor)->put($this->a('/kullanicilar/'.$this->m[$target]->id.'/urunler'), ['access' => $access]);
    }

    private function accessOf(string $key): array
    {
        return ProductAccess::withoutGlobalScope(OrganizationScope::class)
            ->where('membership_id', $this->m[$key]->id)->pluck('role', 'product_key')->all();
    }

    // ── Abonelik ──

    public function test_yalnizca_suresi_icindeki_urunler_aktiftir(): void
    {
        $keys = app(Entitlements::class)->activeProductKeys($this->a);
        sort($keys);

        $this->assertSame(['crm', 'projects'], $keys);
    }

    // ── Erişim verme ──

    public function test_sahip_uyeye_urun_erisimi_verir(): void
    {
        $this->setAccess('sahip', 'uye1', ['crm' => 'staff', 'projects' => 'viewer'])->assertSessionHasNoErrors();

        $this->assertEquals(['crm' => 'staff', 'projects' => 'viewer'], $this->accessOf('uye1'));
        $this->assertSame(1, app(Entitlements::class)->usedSeats($this->a));
    }

    public function test_abonelikte_olmayan_urun_yok_sayilir(): void
    {
        $this->setAccess('sahip', 'uye1', ['hrm' => 'manager', 'crm' => 'staff'])->assertSessionHasNoErrors();

        $this->assertEquals(['crm' => 'staff'], $this->accessOf('uye1'));
    }

    public function test_bos_secim_erisimi_kaldirir(): void
    {
        $this->give('uye1', 'crm');
        $this->setAccess('sahip', 'uye1', ['crm' => ''])->assertSessionHasNoErrors();

        $this->assertSame([], $this->accessOf('uye1'));
    }

    // ── Kapasite ──

    public function test_kapasite_doluysa_yeni_kullaniciya_erisim_verilemez(): void
    {
        $this->give('sahip', 'projects');
        $this->give('uye1', 'crm'); // 2 / 2

        $this->setAccess('sahip', 'uye2', ['crm' => 'staff'])->assertSessionHasErrors('capacity');
        $this->assertSame([], $this->accessOf('uye2'));

        // Zaten yer tutan kişinin erişimini değiştirmek kapasiteyi etkilemez
        $this->setAccess('sahip', 'uye1', ['crm' => 'manager', 'projects' => 'staff'])->assertSessionHasNoErrors();
    }

    public function test_erisim_kaldirilinca_yer_acilir(): void
    {
        $this->give('sahip', 'projects');
        $this->give('uye1', 'crm');

        $this->setAccess('sahip', 'uye1', [])->assertSessionHasNoErrors();
        $this->setAccess('sahip', 'uye2', ['crm' => 'staff'])->assertSessionHasNoErrors();

        $this->assertSame(2, app(Entitlements::class)->usedSeats($this->a));
    }

    public function test_erisimi_olmayan_ve_kapali_uye_kapasiteden_dusmez(): void
    {
        $this->give('uye1', 'crm');
        $this->give('uye2', 'crm');
        Membership::withoutGlobalScope(OrganizationScope::class)->whereKey($this->m['uye2']->id)->update(['status' => 'disabled']);

        // sahip ve yonetici erişimsiz, uye2 kapalı: yalnızca uye1 sayılır
        $this->assertSame(1, app(Entitlements::class)->usedSeats($this->a));
    }

    public function test_suresi_dolan_urunun_erisimi_kapasiteden_dusmez(): void
    {
        $this->give('uye1', 'hrm');

        $this->assertSame(0, app(Entitlements::class)->usedSeats($this->a));
    }

    public function test_kapasite_doluyken_erisimi_olan_kapali_uye_yeniden_acilamaz(): void
    {
        $this->give('sahip', 'projects');
        $this->give('uye1', 'crm');
        $this->give('uye2', 'crm');
        Membership::withoutGlobalScope(OrganizationScope::class)->whereKey($this->m['uye2']->id)->update(['status' => 'disabled']);

        $this->loginAs('sahip')->post($this->a('/kullanicilar/'.$this->m['uye2']->id.'/durum'))->assertSessionHasErrors('capacity');
        $this->assertSame('disabled', Membership::withoutGlobalScope(OrganizationScope::class)->find($this->m['uye2']->id)->status);
    }

    // ── Yetki ──

    public function test_yonetici_sahibin_erisimini_degistiremez_kendisininkini_degistirebilir(): void
    {
        $this->setAccess('yonetici', 'sahip', ['crm' => 'staff'])->assertForbidden();
        $this->setAccess('yonetici', 'yonetici', ['crm' => 'manager'])->assertSessionHasNoErrors();

        $this->assertSame([], $this->accessOf('sahip'));
        $this->assertEquals(['crm' => 'manager'], $this->accessOf('yonetici'));
    }

    public function test_uye_erisim_degistiremez(): void
    {
        $this->setAccess('uye1', 'uye1', ['crm' => 'manager'])->assertForbidden();
        $this->assertSame([], $this->accessOf('uye1'));
    }

    public function test_baska_firmanin_uyesine_erisim_verilemez(): void
    {
        $this->loginAs('sahip')->put($this->a('/kullanicilar/'.$this->m['bsahip']->id.'/urunler'), ['access' => ['projects' => 'staff']])
            ->assertNotFound();
        $this->assertSame([], $this->accessOf('bsahip'));
    }

    // ── Ürün sayfası koruması ──

    public function test_erisimi_olan_urun_sayfasini_acar_rolu_gelir(): void
    {
        $this->give('uye1', 'crm', 'viewer');

        $this->loginAs('uye1')->get($this->a('/crm-deneme'))->assertOk()->assertSee('rol:viewer');
    }

    public function test_erisimi_olmayan_urun_sayfasini_acamaz(): void
    {
        $this->loginAs('uye1')->get($this->a('/crm-deneme'))->assertForbidden();
    }

    public function test_suresi_dolan_urune_erisim_olsa_bile_acilmaz(): void
    {
        $this->give('uye1', 'hrm', 'manager');

        $this->loginAs('uye1')->get($this->a('/ik-deneme'))->assertForbidden();
    }

    // ── Ana sayfa ──

    public function test_ana_sayfada_aktif_urunler_gorunur(): void
    {
        $this->give('uye1', 'crm');

        $this->loginAs('uye1')->get($this->a('/'))
            ->assertOk()
            ->assertSee('Proje Yönetimi')->assertSee('CRM')
            ->assertDontSee('İnsan Kaynakları');
    }
}
