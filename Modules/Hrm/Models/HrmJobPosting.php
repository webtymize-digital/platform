<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** İş ilanı. */
class HrmJobPosting extends Model
{
    use BelongsToOrganization;

    public const STATUS_LABELS = ['draft' => 'Taslak', 'open' => 'Açık', 'paused' => 'Durduruldu', 'closed' => 'Kapandı'];

    protected $table = 'hrm_job_postings';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['posted_at' => 'date', 'deadline' => 'date'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrmDepartment::class, 'department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(HrmPosition::class, 'position_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(HrmApplication::class, 'posting_id');
    }

    /** Son başvuru tarihi geçmiş mi? */
    public function isExpired(): bool
    {
        return $this->deadline !== null && $this->deadline->lt(today());
    }
}
