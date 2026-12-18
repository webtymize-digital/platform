<?php

namespace App\Admin\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Organizations\Models\Organization;
use App\Core\Subscriptions\Entitlements;
use App\Core\Subscriptions\Models\Plan;
use App\Core\Subscriptions\Models\Product;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Subscriptions\Pricing;
use App\Core\Tenancy\OrganizationScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Panel: firmaya ürün tanımlama, ürün süreleri, kapasite paketi ve ödeme dönemi.
 * Süre uzatma şimdilik elle yapılır (ödeme altyapısı bağlanınca otomatikleşebilir).
 */
class SubscriptionController
{
    public function __construct(private Entitlements $entitlements, private Pricing $pricing) {}

    public function edit(Organization $organization): View
    {
        $subscription = $this->subscriptionOf($organization)?->load('plan');

        $items = SubscriptionItem::withoutGlobalScope(OrganizationScope::class)
            ->where('subscription_id', $subscription?->id ?? 0)
            ->get()
            ->keyBy('product_key');

        $activeKeys = $this->entitlements->activeProductKeys($organization);

        return view('admin.organizations.subscription', [
            'organization' => $organization,
            'subscription' => $subscription,
            'products' => Product::orderBy('id')->get(),
            'items' => $items,
            'activeKeys' => $activeKeys,
            'usedSeats' => $this->entitlements->usedSeats($organization),
            'usedStorage' => $this->entitlements->usedStorageBytes($organization),
            'plans' => Plan::where('is_active', true)->orWhere('id', $subscription?->plan_id ?? 0)->orderBy('sort')->get(),
            'quote' => $subscription?->plan && $subscription->billing_period && $activeKeys
                ? $this->pricing->quote($subscription->plan, $activeKeys, $subscription->billing_period)
                : null,
        ]);
    }

    public function update(Request $request, Organization $organization): RedirectResponse
    {
        $productKeys = Product::pluck('key')->all();

        $data = $request->validate([
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'billing_period' => ['nullable', 'in:'.Subscription::PERIOD_MONTHLY.','.Subscription::PERIOD_YEARLY],
            'user_capacity' => ['required_without:plan_id', 'nullable', 'integer', 'min:1', 'max:100000'],
            'storage_gb' => ['required_without:plan_id', 'nullable', 'numeric', 'min:0.1', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['array'],
            'items.*.enabled' => ['nullable', 'boolean'],
            'items.*.starts_at' => ['nullable', 'date'],
            'items.*.ends_at' => ['nullable', 'date'],
        ], [], [
            'plan_id' => 'paket', 'billing_period' => 'ödeme dönemi', 'user_capacity' => 'kullanıcı kapasitesi',
            'storage_gb' => 'depolama', 'notes' => 'not',
        ]);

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

        // Paket seçildiyse limitler paketten gelir; seçilmediyse (özel) elle girilen değerler
        $plan = ! empty($data['plan_id']) ? Plan::find($data['plan_id']) : null;
        $limits = $plan
            ? ['user_capacity' => $plan->max_users, 'storage_mb' => $plan->storage_mb]
            : ['user_capacity' => (int) $data['user_capacity'], 'storage_mb' => (int) round($data['storage_gb'] * 1024)];

        DB::transaction(function () use ($organization, $data, $productKeys, $plan, $limits) {
            $organization->update($limits);

            $subscription = $this->subscriptionOf($organization) ?? Subscription::create(['organization_id' => $organization->id]);
            $subscription->update([
                'notes' => $data['notes'] ?? null,
                'plan_id' => $plan?->id,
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
            $organization->name.' aboneliğini güncelledi: '.($plan?->name ?? 'özel paket').', '
                .(implode(', ', $this->entitlements->activeProductKeys($organization)) ?: 'aktif ürün yok'),
            $organization,
            ['organization_id' => $organization->id, 'items' => $data['items'] ?? [], 'plan_id' => $plan?->id] + $limits,
        );

        return redirect()->route('panel.subscriptions.edit', $organization)->with('status', 'Abonelik kaydedildi.');
    }

    private function subscriptionOf(Organization $organization): ?Subscription
    {
        return Subscription::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organization->id)->first();
    }
}
