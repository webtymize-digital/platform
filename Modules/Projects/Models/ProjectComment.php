<?php

namespace Modules\Projects\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Görev yorumu. */
class ProjectComment extends Model
{
    use BelongsToOrganization;

    protected $table = 'projects_comments';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(ProjectTask::class, 'task_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }
}
