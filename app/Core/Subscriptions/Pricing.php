<?php

namespace App\Core\Subscriptions;

use App\Core\Subscriptions\Models\BundlePrice;
use App\Core\Subscriptions\Models\Plan;
use App\Core\Subscriptions\Models\Product;
use App\Core\Subscriptions\Models\ProductPrice;
use App\Core\Subscriptions\Models\Subscription;

/**
 * Fiyat hesabı. Tüm fiyatlar KDV dahildir (%20).
 *
 *  - Tek ürün: ürünün seçili paketteki fiyatı.
 *  - Birden fazla ürün: ürün fiyatlarının toplamı; bu kombinasyon için panelde indirimli
 *    toplam fiyat tanımlıysa ve daha düşükse o uygulanır.
 */
class Pricing
{
    public const VAT_RATE = 0.20;

    /**
     * @param  string[]  $productKeys
     * @return array{period: string, items: array<int, array{key: string, name: string, price: ?float}>, subtotal: ?float, bundle: ?float, total: ?float, discount: float, vat: ?float, complete: bool}
     */
    public function quote(Plan $plan, array $productKeys, string $period): array
    {
        $column = $period === Subscription::PERIOD_YEARLY ? 'yearly_price' : 'monthly_price';
        $keys = explode(',', BundlePrice::normalizeKeys($productKeys));
        $keys = $keys === [''] ? [] : $keys;

        $names = Product::whereIn('key', $keys)->pluck('name', 'key');
        $prices = ProductPrice::where('plan_id', $plan->id)->whereIn('product_key', $keys)->pluck($column, 'product_key');

        $items = [];
        $complete = $keys !== [];
        foreach ($keys as $key) {
            $price = $prices[$key] ?? null;
            $complete = $complete && $price !== null;
            $items[] = ['key' => $key, 'name' => $names[$key] ?? $key, 'price' => $price !== null ? (float) $price : null];
        }

        $subtotal = $complete ? array_sum(array_column($items, 'price')) : null;

        $bundle = null;
        if (count($keys) > 1) {
            $value = BundlePrice::where('plan_id', $plan->id)->where('product_keys', implode(',', $keys))->value($column);
            $bundle = $value !== null ? (float) $value : null;
        }

        $total = match (true) {
            $bundle !== null && $subtotal !== null => min($bundle, $subtotal),
            $bundle !== null => $bundle,
            default => $subtotal,
        };

        return [
            'period' => $period,
            'items' => $items,
            'subtotal' => $subtotal,
            'bundle' => $bundle,
            'total' => $total,
            'discount' => ($subtotal !== null && $total !== null) ? round($subtotal - $total, 2) : 0.0,
            'vat' => $total !== null ? self::vatIncluded($total) : null,
            'complete' => $total !== null,
        ];
    }

    /** KDV dahil tutarın içindeki KDV. */
    public static function vatIncluded(float $grossAmount): float
    {
        return round($grossAmount - $grossAmount / (1 + self::VAT_RATE), 2);
    }

    public static function format(?float $amount): string
    {
        return $amount === null ? '—' : number_format($amount, 2, ',', '.').' ₺';
    }
}
