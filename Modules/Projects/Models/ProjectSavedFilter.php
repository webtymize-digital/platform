<?php

namespace Modules\Projects\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Kullanıcıya özel kayıtlı görev filtresi (arama sayfası parametreleri). */
class ProjectSavedFilter extends Model
{
    use BelongsToOrganization;

    protected $table = 'projects_saved_filters';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['params' => 'array'];
    }
}
