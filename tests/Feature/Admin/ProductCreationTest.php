<?php

namespace Tests\Feature\Admin;

use App\Admin\Models\AdminUser;
use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Product;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCreationTest extends TestCase
{
    use RefreshDatabase;

    private function panel(string $path): string
    {
        return 'http://panel.'.config('platform.domain').$path;
    }

    private function asAdmin(): void
    {
        $this->actingAs(AdminUser::create(['name' => 'Y', 'email' => 'y@webtymize.test', 'password' => 'cok-gizli-sifre']), 'admin');
    }

    public function test_yeni_urun_eklenir_ve_listelenir(): void
    {
        $this->asAdmin();

        $this->post($this->panel('/urunler'), ['key' => ' Muhasebe ', 'name' => 'Muhasebe', 'is_active' => 1])
            ->assertSessionHasNoErrors()
            ->assertRedirect($this->panel('/urunler'));

        $this->assertDatabaseHas('products', ['key' => 'muhasebe', 'name' => 'Muhasebe', 'is_active' => true]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'product.created', 'organization_id' => null]);
        $this->get($this->panel('/urunler'))->assertOk()->assertSee('Muhasebe');
        // Fiyat ekranında da görünür
        $this->get($this->panel('/paketler'))->assertOk()->assertSee('Muhasebe');
    }

    public function test_gecersiz_ve_tekrar_eden_anahtar_reddedilir(): void
    {
        $this->asAdmin();

        foreach (['1abc', 'a', 'crm,hrm', 'Ürün', 'bosluk var', str_repeat('a', 31)] as $key) {
            $this->post($this->panel('/urunler'), ['key' => $key, 'name' => 'X', 'is_active' => 1])->assertSessionHasErrors('key');
        }
        $this->post($this->panel('/urunler'), ['key' => 'crm', 'name' => 'Başka CRM', 'is_active' => 1])->assertSessionHasErrors('key');

        $this->assertSame(3, Product::count());
    }

    public function test_ad_zorunludur(): void
    {
        $this->asAdmin();

        $this->post($this->panel('/urunler'), ['key' => 'muhasebe', 'name' => '', 'is_active' => 1])->assertSessionHasErrors('name');
    }

    public function test_giris_yapmamis_yonetici_urun_ekleyemez(): void
    {
        $this->post($this->panel('/urunler'), ['key' => 'muhasebe', 'name' => 'Muhasebe', 'is_active' => 1])->assertRedirect();

        $this->assertDatabaseMissing('products', ['key' => 'muhasebe']);
    }

    public function test_modulu_olmayan_urun_firma_ana_sayfasini_bozmaz(): void
    {
        Product::create(['key' => 'muhasebe', 'name' => 'Muhasebe', 'is_active' => true]);
        $org = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $subscription = Subscription::create(['organization_id' => $org->id]);
        SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'muhasebe', 'starts_at' => now()->subDay()->toDateString()]);

        $user = User::create(['name' => 'Sahip', 'email' => 'sahip@test.com', 'password' => 'x']);
        $membership = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'role' => 'owner']);
        ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $membership->id, 'product_key' => 'muhasebe', 'role' => 'manager']);

        $this->actingAs($user, 'web')
            ->withSession([LoginController::SESSION_KEY => $org->id])
            ->get('http://firmaa.'.config('platform.domain').'/')
            ->assertOk()
            ->assertSee('Muhasebe')
            ->assertSee('Yakında');
    }
}
