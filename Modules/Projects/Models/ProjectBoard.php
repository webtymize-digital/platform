<?php

namespace Modules\Projects\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kanban panosu: bir projenin sütunları ve isteğe bağlı yatay iş alanları vardır. */
class ProjectBoard extends Model
{
    use BelongsToOrganization;

    protected $table = 'projects_boards';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'use_swimlanes' => 'boolean', 'archived_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function columns(): HasMany
    {
        return $this->hasMany(ProjectColumn::class, 'board_id')->orderBy('position')->orderBy('id');
    }

    public function swimlanes(): HasMany
    {
        return $this->hasMany(ProjectSwimlane::class, 'board_id')->orderBy('position')->orderBy('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class, 'board_id');
    }
}
