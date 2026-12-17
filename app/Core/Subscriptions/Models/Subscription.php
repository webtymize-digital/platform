<?php

namespace App\Core\Subscriptions\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Firmanın tek abonelik kaydı; ürünler kalem olarak bağlıdır. */
class Subscription extends Model
{
    use BelongsToOrganization;

    public const PERIOD_MONTHLY = 'monthly';
    public const PERIOD_YEARLY = 'yearly';

    public const PERIOD_LABELS = [
        self::PERIOD_MONTHLY => 'Aylık',
        self::PERIOD_YEARLY => 'Yıllık',
    ];

    protected $fillable = ['organization_id', 'capacity_tier_id', 'billing_period', 'status', 'notes'];

    public function tier(): BelongsTo
    {
        return $this->belongsTo(CapacityTier::class, 'capacity_tier_id');
    }

    /** Tahmini dönem tutarı: paket fiyatı × aktif ürün sayısı (paket veya dönem yoksa null). */
    public function estimatedPrice(int $activeProductCount): ?float
    {
        if (! $this->tier || ! $this->billing_period) {
            return null;
        }

        return $this->tier->priceFor($this->billing_period) * $activeProductCount;
    }

    public function items(): HasMany
    {
        return $this->hasMany(SubscriptionItem::class);
    }
}
