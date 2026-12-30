<?php

namespace Modules\Projects\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Model;

/** Proje ve görev işlem geçmişi: kim, ne zaman, ne yaptı. Kayıtlar değiştirilmez. */
class ProjectActivity extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $table = 'projects_activities';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** İşlemi yapan kullanıcıyla birlikte geçmişe yeni bir satır ekler. */
    public static function log(Project|int $project, ?ProjectTask $task, string $event, string $summary): self
    {
        $membership = app(CurrentOrganization::class)->membership();
        $user = auth('web')->user();

        return static::create([
            'project_id' => $project instanceof Project ? $project->id : $project,
            'task_id' => $task?->id,
            'membership_id' => $membership?->id,
            'actor_name' => $user?->name,
            'event' => $event,
            'summary' => mb_substr($summary, 0, 300),
        ]);
    }
}
