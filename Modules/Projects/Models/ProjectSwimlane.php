<?php

namespace Modules\Projects\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Yatay iş alanı (swimlane): panodaki görevleri yatay gruplara ayırır; kullanılmıyorsa panoda yer kaplamaz. */
class ProjectSwimlane extends Model
{
    use BelongsToOrganization;

    protected $table = 'projects_swimlanes';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
