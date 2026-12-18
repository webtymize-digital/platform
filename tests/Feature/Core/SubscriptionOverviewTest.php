<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Subscriptions\Models\BundlePrice;
use App\Core\Subscriptions\Models\Plan;
use App\Core\Subscriptions\Models\ProductPrice;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionOverviewTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();

        $plan = Plan::where('key', 'business')->firstOrFail();
        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 10, 'storage_mb' => 5120]);
        $b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 50]);

        ProductPrice::create(['plan_id' => $plan->id, 'product_key' => 'crm', 'monthly_price' => 400, 'yearly_price' => 4000]);
        ProductPrice::create(['plan_id' => $plan->id, 'product_key' => 'hrm', 'monthly_price' => 300, 'yearly_price' => 3000]);
        BundlePrice::create(['plan_id' => $plan->id, 'product_keys' => 'crm,hrm', 'monthly_price' => 500, 'yearly_price' => 5000]);

        $sub = Subscription::create(['organization_id' => $this->a->id, 'plan_id' => $plan->id, 'billing_period' => 'monthly']);
        foreach (['crm', 'hrm'] as $key) {
            SubscriptionItem::create(['organization_id' => $this->a->id, 'subscription_id' => $sub->id, 'product_key' => $key, 'starts_at' => now()->subMonth()->toDateString()]);
        }

        $bSub = Subscription::create(['organization_id' => $b->id]);
        SubscriptionItem::create(['organization_id' => $b->id, 'subscription_id' => $bSub->id, 'product_key' => 'projects', 'starts_at' => '2020-01-01']);

        foreach (['owner', 'admin', 'member'] as $role) {
            $this->u[$role] = User::create(['name' => $role, 'email' => $role.'@test.com', 'password' => 'x']);
            Membership::create(['organization_id' => $this->a->id, 'user_id' => $this->u[$role]->id, 'role' => $role]);
        }
    }

    private function getAs(string $role, string $path = '/abonelik')
    {
        return $this->actingAs($this->u[$role], 'web')
            ->withSession([LoginController::SESSION_KEY => $this->a->id])
            ->get('http://firmaa.'.config('platform.domain').$path);
    }

    public function test_sahip_paketini_limitlerini_ve_indirimli_tutari_gorur(): void
    {
        $this->getAs('owner')->assertOk()
            ->assertSee('Business')
            ->assertSee('0 / 10')            // kullanıcı
            ->assertSee('5 GB')              // depolama limiti
            ->assertSee('Birlikte alım indirimi')
            ->assertSee('200,00 ₺')          // 700 − 500
            ->assertSee('500,00 ₺')          // toplam, KDV dahil
            ->assertSee('KDV dahil')
            ->assertDontSee('01.01.2020');   // B'nin kaydı
    }

    public function test_yonetici_ve_uye_abonelik_sayfasini_goremez(): void
    {
        $this->getAs('admin')->assertForbidden();
        $this->getAs('member')->assertForbidden();
    }

    public function test_menude_abonelik_ve_odeme_yalnizca_sahibe_gorunur(): void
    {
        $this->getAs('owner', '/')->assertSee('/abonelik', false)->assertSee('/odeme', false);
        $this->getAs('admin', '/')->assertDontSee('/abonelik', false)->assertDontSee('/odeme', false);
    }
}
