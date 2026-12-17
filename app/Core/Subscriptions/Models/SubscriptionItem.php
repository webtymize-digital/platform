<?php

namespace App\Core\Subscriptions\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Abonelikteki bir ürün ve süresi. Süresi dolarsa yalnızca o ürün kapanır, veri silinmez. */
class SubscriptionItem extends Model
{
    use BelongsToOrganization;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = ['organization_id', 'subscription_id', 'product_key', 'starts_at', 'ends_at', 'status'];

    protected function casts(): array
    {
        return ['starts_at' => 'date', 'ends_at' => 'date'];
    }

    public function isCurrentlyActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && $this->starts_at !== null && $this->starts_at->lte(today())
            && ($this->ends_at === null || $this->ends_at->gte(today()));
    }
}
