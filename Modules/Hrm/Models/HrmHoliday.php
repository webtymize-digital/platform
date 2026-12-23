<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Resmi tatil; izin gününe sayılmaz. */
class HrmHoliday extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_holidays';

    protected $fillable = ['organization_id', 'date', 'name'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
