<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Pozisyon bazlı ücret aralığı (brüt, aylık). */
class HrmSalaryBand extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_salary_bands';

    protected $fillable = ['organization_id', 'position_id', 'min_gross', 'max_gross'];

    protected $hidden = ['min_gross', 'max_gross'];

    protected function casts(): array
    {
        return ['min_gross' => 'encrypted', 'max_gross' => 'encrypted'];
    }
}
