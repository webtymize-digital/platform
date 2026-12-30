<?php

namespace Modules\Projects\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pano sütunu. Silinirken görevleri silinmez, başka sütuna taşınır; "tamamlandı" sütunu görevi bitmiş sayar. */
class ProjectColumn extends Model
{
    use BelongsToOrganization;

    protected $table = 'projects_columns';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['is_done' => 'boolean', 'is_active' => 'boolean'];
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(ProjectBoard::class, 'board_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class, 'column_id')->orderBy('position')->orderBy('id');
    }
}
