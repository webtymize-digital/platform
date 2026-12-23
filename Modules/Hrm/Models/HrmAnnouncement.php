<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrmAnnouncement extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_announcements';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['publish_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrmDepartment::class, 'department_id');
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
