<?php

namespace App\Core\Subscriptions\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Firmanın tek abonelik kaydı; ürünler kalem olarak bağlıdır. */
class Subscription extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['organization_id', 'status', 'notes'];

    public function items(): HasMany
    {
        return $this->hasMany(SubscriptionItem::class);
    }
}
