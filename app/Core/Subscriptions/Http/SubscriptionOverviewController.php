<?php

namespace App\Core\Subscriptions\Http;

use App\Core\Subscriptions\Entitlements;
use App\Core\Subscriptions\Models\Product;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Subscriptions\Pricing;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Abonelik ve paket: /abonelik (yalnızca Sahip). Değişiklikler şimdilik Webtymize üzerinden yapılır. */
class SubscriptionOverviewController
{
    public function __invoke(Request $request, CurrentOrganization $current, Entitlements $entitlements, Pricing $pricing): View
    {
        Gate::forUser($request->user('web'))->authorize('subscription.view');

        $organization = $current->getOrFail();
        $subscription = Subscription::with('plan')->first();   // global scope + RLS: yalnızca bu firmanınki
        $items = SubscriptionItem::get()->keyBy('product_key');
        $activeKeys = $entitlements->activeProductKeys($organization);

        $rows = Product::orderBy('id')->get()->map(function (Product $product) use ($items, $activeKeys) {
            $item = $items->get($product->key);

            return [
                'name' => $product->name,
                'item' => $item,
                'status' => match (true) {
                    in_array($product->key, $activeKeys, true) => ['Aktif', 'active'],
                    $item && $item->status === SubscriptionItem::STATUS_ACTIVE && $item->starts_at?->isFuture() => ['Başlamadı', 'role'],
                    $item && $item->status === SubscriptionItem::STATUS_ACTIVE => ['Süresi doldu', 'disabled'],
                    default => ['Abonelikte yok', ''],
                },
            ];
        });

        return view('core.subscription.show', [
            'organization' => $organization,
            'subscription' => $subscription,
            'rows' => $rows,
            'usedSeats' => $entitlements->usedSeats($organization),
            'usedStorage' => $entitlements->usedStorageBytes($organization),
            'storageLimit' => $entitlements->storageLimitBytes($organization),
            'quote' => $subscription?->plan && $subscription->billing_period && $activeKeys
                ? $pricing->quote($subscription->plan, $activeKeys, $subscription->billing_period)
                : null,
        ]);
    }
}
