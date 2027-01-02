<?php

namespace Modules\Crm\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Announcement extends Model
{
    use BelongsToOrganization;

    protected $table = 'crm_announcements';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['publish_at' => 'datetime', 'expires_at' => 'datetime', 'notified_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'created_by_membership_id');
    }

    /** Şu an yayında olanlar. */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where('publish_at', '<=', now())->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** scheduled | live | expired */
    public function state(): string
    {
        if ($this->publish_at->isFuture()) {
            return 'scheduled';
        }

        return $this->expires_at && $this->expires_at->isPast() ? 'expired' : 'live';
    }
}
