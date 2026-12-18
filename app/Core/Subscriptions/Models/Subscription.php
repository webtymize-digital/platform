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

    protected $fillable = ['organization_id', 'plan_id', 'billing_period', 'status', 'notes'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SubscriptionItem::class);
    }
}
