<?php

namespace Database\Seeders;

use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Plan;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Yalnızca yerel geliştirme verisi. Şifreler: "password" */
    public function run(): void
    {
        $webtymize = Organization::updateOrCreate(['subdomain' => 'webtymize'], ['name' => 'Webtymize Digital', 'status' => 'active', 'user_capacity' => 25]);
        $deneme = Organization::updateOrCreate(['subdomain' => 'deneme'], ['name' => 'Deneme Firması', 'status' => 'active', 'user_capacity' => 5]);
        Organization::updateOrCreate(['subdomain' => 'askida'], ['name' => 'Askıdaki Firma', 'status' => 'suspended', 'user_capacity' => 5]);

        $fatma = User::updateOrCreate(['email' => 'fatma@webtymize.test'], ['name' => 'Fatma Yıldız', 'password' => 'password']);
        $ali = User::updateOrCreate(['email' => 'ali@deneme.test'], ['name' => 'Ali Deneme', 'password' => 'password']);

        // Fatma: Webtymize'de sahip, Deneme'de üye (bir kullanıcı birden fazla firmada olabilir)
        Membership::updateOrCreate(['organization_id' => $webtymize->id, 'user_id' => $fatma->id], ['role' => 'owner']);
        Membership::updateOrCreate(['organization_id' => $deneme->id, 'user_id' => $fatma->id], ['role' => 'member']);
        // Ali: yalnızca Deneme'de sahip
        Membership::updateOrCreate(['organization_id' => $deneme->id, 'user_id' => $ali->id], ['role' => 'owner']);

        // Abonelikler: Webtymize'de üç ürün, Deneme'de Proje Yönetimi ve CRM
        $this->subscribe($webtymize, ['projects', 'crm', 'hrm'], 'pro');
        $this->subscribe($deneme, ['projects', 'crm'], 'baslangic');

        // Ürün erişimleri
        $fatmaW = Membership::where('organization_id', $webtymize->id)->where('user_id', $fatma->id)->first();
        $aliD = Membership::where('organization_id', $deneme->id)->where('user_id', $ali->id)->first();
        foreach (['projects', 'crm', 'hrm'] as $key) {
            ProductAccess::updateOrCreate(['membership_id' => $fatmaW->id, 'product_key' => $key], ['organization_id' => $webtymize->id, 'role' => 'manager']);
        }
        ProductAccess::updateOrCreate(['membership_id' => $aliD->id, 'product_key' => 'projects'], ['organization_id' => $deneme->id, 'role' => 'manager']);
    }

    private function subscribe(Organization $organization, array $productKeys, string $planKey): void
    {
        $plan = Plan::where('key', $planKey)->firstOrFail();
        $organization->update(['user_capacity' => $plan->max_users, 'storage_mb' => $plan->storage_mb]);
        $subscription = Subscription::updateOrCreate(['organization_id' => $organization->id], ['status' => 'active', 'plan_id' => $plan->id, 'billing_period' => 'yearly']);

        foreach ($productKeys as $key) {
            SubscriptionItem::updateOrCreate(
                ['subscription_id' => $subscription->id, 'product_key' => $key],
                ['organization_id' => $organization->id, 'starts_at' => now()->toDateString(), 'ends_at' => null, 'status' => 'active'],
            );
        }
    }
}
