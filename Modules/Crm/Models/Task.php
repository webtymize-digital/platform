<?php

namespace Modules\Crm\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** CRM görevi: bir kayda bağlanabilir, bir kullanıcıya atanır, isteğe bağlı hatırlatması vardır. */
class Task extends Model
{
    use BelongsToOrganization;

    public const STATUSES = ['assigned' => 'Atandı', 'in_progress' => 'Devam Ediyor', 'done' => 'Tamamlandı'];

    public const PRIORITIES = ['low' => 'Düşük', 'normal' => 'Normal', 'high' => 'Yüksek'];

    protected $table = 'crm_tasks';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['start_at' => 'datetime', 'due_at' => 'datetime', 'remind_at' => 'datetime', 'reminded_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_membership_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority] ?? $this->priority;
    }

    public function isDone(): bool
    {
        return $this->status === 'done';
    }

    public function isOverdue(): bool
    {
        return ! $this->isDone() && $this->due_at !== null && $this->due_at->isPast();
    }
}
