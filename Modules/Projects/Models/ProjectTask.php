<?php

namespace Modules\Projects\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Görev: sütun içinde sıralı kart; sorumlu, katılımcılar, alt görevler, yorumlar ve işlem geçmişi taşır. */
class ProjectTask extends Model
{
    use BelongsToOrganization;

    protected $table = 'projects_tasks';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'due_date' => 'date', 'completed_at' => 'datetime', 'archived_at' => 'datetime', 'labels' => 'array', 'legacy_files' => 'array'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(ProjectBoard::class, 'board_id');
    }

    public function column(): BelongsTo
    {
        return $this->belongsTo(ProjectColumn::class, 'column_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'assignee_membership_id');
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(Membership::class, 'projects_task_participants', 'task_id', 'membership_id')->withTimestamps();
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(ProjectSubtask::class, 'task_id')->orderBy('position')->orderBy('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ProjectComment::class, 'task_id')->orderBy('id');
    }

    /** Göreve eklenen dosyalar (ortak dosya servisi). */
    public function files(): MorphMany
    {
        return $this->morphMany(\App\Core\Files\Models\StoredFile::class, 'owner');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ProjectActivity::class, 'task_id')->latest('id');
    }

    public function isOverdue(): bool
    {
        return $this->due_date !== null && $this->completed_at === null && $this->due_date->lt(today());
    }

    /** Alt görevlerden ilerleme yüzdesi; alt görev yoksa tamamlandıysa 100, değilse 0. */
    public function progress(): int
    {
        $subs = $this->relationLoaded('subtasks') ? $this->subtasks : $this->subtasks()->get();
        if ($subs->isEmpty()) {
            return $this->completed_at ? 100 : 0;
        }

        return (int) round($subs->whereNotNull('done_at')->count() / $subs->count() * 100);
    }
}
