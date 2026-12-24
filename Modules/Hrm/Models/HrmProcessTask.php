<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrmProcessTask extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_process_tasks';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'is_done' => 'boolean', 'done_at' => 'datetime'];
    }

    public function process(): BelongsTo
    {
        return $this->belongsTo(HrmProcess::class, 'process_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'assignee_id');
    }

    public function isOverdue(): bool
    {
        return ! $this->is_done && $this->due_date !== null && $this->due_date->isPast() && ! $this->due_date->isToday();
    }
}
