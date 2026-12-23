<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** İş unvanı (aktif/pasif yapılabilir; kayıtlar silinmeden pasife alınır). */
class HrmJobTitle extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_job_titles';

    protected $fillable = ['organization_id', 'name', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
