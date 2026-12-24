<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Hedef: personele ya da departmana ait. */
class HrmGoal extends Model
{
    use BelongsToOrganization;

    public const STATUS_LABELS = ['pending' => 'Onay bekliyor', 'active' => 'Sürüyor', 'rejected' => 'Reddedildi', 'completed' => 'Tamamlandı', 'cancelled' => 'İptal edildi'];

    protected $table = 'hrm_goals';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'decided_at' => 'datetime', 'target_value' => 'float', 'current_value' => 'float'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrmDepartment::class, 'department_id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(HrmGoalUpdate::class, 'goal_id')->orderByDesc('id');
    }

    /** Tamamlanma oranı (0-100). */
    public function progress(): int
    {
        return $this->target_value > 0 ? (int) min(100, max(0, round($this->current_value / $this->target_value * 100))) : 0;
    }
}
