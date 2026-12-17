<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Subscriptions\Models\CapacityTier;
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

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 50]);

        $tier = CapacityTier::create(['min_users' => 1, 'max_users' => 5, 'monthly_price' => 500, 'yearly_price' => 5000]);
        $sub = Subscription::create(['organization_id' => $this->a->id, 'capacity_tier_id' => $tier->id, 'billing_period' => 'monthly']);
        SubscriptionItem::create(['organization_id' => $this->a->id, 'subscription_id' => $sub->id, 'product_key' => 'crm', 'starts_at' => now()->subMonth()->toDateString()]);
        SubscriptionItem::create(['organization_id' => $this->a->id, 'subscription_id' => $sub->id, 'product_key' => 'hrm', 'starts_at' => now()->subYear()->toDateString(), 'ends_at' => now()->subDay()->toDateString()]);

        $bSub = Subscription::create(['organization_id' => $b->id, 'notes' => 'B firmasının gizli notu']);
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

    public function test_sahip_kendi_aboneligini_gorur(): void
    {
        $this->getAs('owner')->assertOk()
            ->assertSee('1–5 kullanıcı')
            ->assertSee('Aylık')
            ->assertSee('500,00 ₺')          // 1 aktif ürün × 500
            ->assertSee('Süresi doldu')      // İK
            ->assertSee('Abonelikte yok')    // Proje Yönetimi
            ->assertDontSee('01.01.2020');   // B'nin kaydı
    }

    public function test_yonetici_ve_uye_abonelik_sayfasini_goremez(): void
    {
        $this->getAs('admin')->assertForbidden();
        $this->getAs('member')->assertForbidden();
    }

    public function test_menude_abonelik_yalnizca_sahibe_gorunur(): void
    {
        $this->getAs('owner', '/')->assertSee('/abonelik', false);
        $this->getAs('admin', '/')->assertDontSee('/abonelik', false);
    }
}
