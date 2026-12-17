<?php

namespace App\Admin\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Organizations\Models\Organization;
use App\Core\Subscriptions\Entitlements;
use App\Core\Subscriptions\Models\CapacityTier;
use App\Core\Subscriptions\Models\Product;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\OrganizationScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Panel: firmaya ürün tanımlama, ürün süreleri ve kullanıcı kapasitesi. */
class SubscriptionController
{
    public function __construct(private Entitlements $entitlements) {}

    public function edit(Organization $organization): View
    {
        $subscription = $this->subscriptionOf($organization);

        $items = SubscriptionItem::withoutGlobalScope(OrganizationScope::class)
            ->where('subscription_id', $subscription?->id ?? 0)
            ->get()
            ->keyBy('product_key');

        return view('admin.organizations.subscription', [
            'organization' => $organization,
            'subscription' => $subscription,
            'products' => Product::orderBy('id')->get(),
            'items' => $items,
            'activeKeys' => $this->entitlements->activeProductKeys($organization),
            'usedSeats' => $this->entitlements->usedSeats($organization),
            'tiers' => CapacityTier::where('is_active', true)->orWhere('id', $subscription?->capacity_tier_id ?? 0)->orderBy('min_users')->get(),
        ]);
    }

    public function update(Request $request, Organization $organization): RedirectResponse
    {
        $productKeys = Product::pluck('key')->all();

        $data = $request->validate([
            'capacity_tier_id' => ['nullable', 'integer', 'exists:capacity_tiers,id'],
            'billing_period' => ['nullable', 'in:'.Subscription::PERIOD_MONTHLY.','.Subscription::PERIOD_YEARLY],
            'user_capacity' => ['required_without:capacity_tier_id', 'nullable', 'integer', 'min:1', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['array'],
            'items.*.enabled' => ['nullable', 'boolean'],
            'items.*.starts_at' => ['nullable', 'date'],
            'items.*.ends_at' => ['nullable', 'date'],
        ], [], ['user_capacity' => 'kullanıcı kapasitesi', 'notes' => 'not', 'capacity_tier_id' => 'kapasite paketi', 'billing_period' => 'ödeme dönemi']);

        // Paket seçildiyse kapasite paketin üst sınırıdır; seçilmediyse elle girilen değer geçerli
        $tier = ! empty($data['capacity_tier_id']) ? CapacityTier::find($data['capacity_tier_id']) : null;
        $data['user_capacity'] = $tier ? $tier->max_users : (int) $data['user_capacity'];

        $errors = [];
        foreach ($data['items'] ?? [] as $key => $item) {
            if (! in_array($key, $productKeys, true) || empty($item['enabled'])) {
                continue;
            }
            if (empty($item['starts_at'])) {
                $errors["items.$key.starts_at"] = 'Açık ürün için başlangıç tarihi zorunludur.';
            } elseif (! empty($item['ends_at']) && $item['ends_at'] < $item['starts_at']) {
                $errors["items.$key.ends_at"] = 'Bitiş tarihi başlangıçtan önce olamaz.';
            }
        }
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        DB::transaction(function () use ($organization, $data, $productKeys, $tier) {
            $organization->update(['user_capacity' => $data['user_capacity']]);

            $subscription = $this->subscriptionOf($organization) ?? Subscription::create(['organization_id' => $organization->id]);
            $subscription->update([
                'notes' => $data['notes'] ?? null,
                'capacity_tier_id' => $tier?->id,
                'billing_period' => $data['billing_period'] ?? null,
            ]);

            foreach ($productKeys as $key) {
                $item = $data['items'][$key] ?? [];
                $existing = SubscriptionItem::withoutGlobalScope(OrganizationScope::class)
                    ->where('subscription_id', $subscription->id)->where('product_key', $key)->first();

                if (! empty($item['enabled'])) {
                    $values = ['starts_at' => $item['starts_at'], 'ends_at' => ($item['ends_at'] ?? null) ?: null, 'status' => SubscriptionItem::STATUS_ACTIVE];
                    $existing
                        ? $existing->update($values)
                        : SubscriptionItem::create($values + ['organization_id' => $organization->id, 'subscription_id' => $subscription->id, 'product_key' => $key]);
                } elseif ($existing) {
                    // Ürün kapatılır; erişim kayıtları ve ürün verisi silinmez
                    $existing->update(['status' => SubscriptionItem::STATUS_CANCELLED]);
                }
            }
        });

        app(AuditLogger::class)->panel(
            'subscription.updated',
            $organization->name.' aboneliğini güncelledi: '.(implode(', ', $this->entitlements->activeProductKeys($organization)) ?: 'aktif ürün yok').', kapasite '.$organization->user_capacity,
            $organization,
            ['organization_id' => $organization->id, 'items' => $data['items'] ?? [], 'user_capacity' => $data['user_capacity']],
        );

        return redirect()->route('panel.subscriptions.edit', $organization)->with('status', 'Abonelik kaydedildi.');
    }

    private function subscriptionOf(Organization $organization): ?Subscription
    {
        return Subscription::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organization->id)->first();
    }
}
