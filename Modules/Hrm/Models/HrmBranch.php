<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Şube (aktif/pasif yapılabilir; kayıtlar silinmeden pasife alınır). */
class HrmBranch extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_branches';

    protected $fillable = ['organization_id', 'name', 'description', 'city', 'address', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
