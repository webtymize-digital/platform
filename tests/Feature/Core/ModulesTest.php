<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModulesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private User $user;
    private Membership $membership;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $subscription = Subscription::create(['organization_id' => $this->a->id]);
        foreach (['projects', 'crm'] as $key) {
            SubscriptionItem::create(['organization_id' => $this->a->id, 'subscription_id' => $subscription->id, 'product_key' => $key, 'starts_at' => now()->subDay()->toDateString()]);
        }

        $this->user = User::create(['name' => 'Ayşe', 'email' => 'ayse@test.com', 'password' => 'x']);
        $this->membership = Membership::create(['organization_id' => $this->a->id, 'user_id' => $this->user->id, 'role' => 'member']);
        ProductAccess::create(['organization_id' => $this->a->id, 'membership_id' => $this->membership->id, 'product_key' => 'crm', 'role' => 'staff']);
    }

    private function get_(string $path)
    {
        return $this->actingAs($this->user, 'web')
            ->withSession([LoginController::SESSION_KEY => $this->a->id])
            ->get('http://firmaa.'.config('platform.domain').$path);
    }

    public function test_erisimi_olan_modulu_acar(): void
    {
        $this->get_('/crm')->assertOk()->assertSee('Son Eklenen Şirketler')->assertSee('Yeni Şirket');
    }

    public function test_abonelikte_olup_erisimi_olmayan_modul_acilmaz(): void
    {
        $this->get_('/projeler')->assertForbidden();
    }

    public function test_abonelikte_olmayan_modul_acilmaz(): void
    {
        $this->get_('/ik')->assertForbidden();
    }

    public function test_giris_yapmadan_modul_acilmaz(): void
    {
        $this->get('http://firmaa.'.config('platform.domain').'/crm')->assertRedirect('http://firmaa.'.config('platform.domain').'/giris');
    }

    public function test_ana_sayfada_erisilen_modulun_baglantisi_var(): void
    {
        $this->get_('/')->assertOk()->assertSee('/crm', false);
    }
}
