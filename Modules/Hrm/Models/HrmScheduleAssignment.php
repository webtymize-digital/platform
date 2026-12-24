<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bir çalışma düzenini departmana ya da personele, belirli tarihten itibaren atar. Eski atamalar geçmiş olarak kalır. */
class HrmScheduleAssignment extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_schedule_assignments';

    protected $fillable = ['organization_id', 'target_type', 'target_id', 'schedule_id', 'valid_from'];

    protected function casts(): array
    {
        return ['valid_from' => 'date'];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(HrmWorkSchedule::class, 'schedule_id');
    }
}
