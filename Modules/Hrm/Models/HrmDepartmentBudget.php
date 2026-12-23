<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Departman bazlı yıllık ücret bütçesi (aylık toplam brüt). */
class HrmDepartmentBudget extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_department_budgets';

    protected $fillable = ['organization_id', 'department_id', 'year', 'monthly_gross'];

    protected $hidden = ['monthly_gross'];

    protected function casts(): array
    {
        return ['monthly_gross' => 'encrypted', 'year' => 'integer'];
    }
}
