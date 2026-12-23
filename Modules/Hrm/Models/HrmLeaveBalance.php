<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Elle ayarlanmış yıllık izin hakkı (türün kuralını o yıl için geçersiz kılar). */
class HrmLeaveBalance extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_leave_balances';

    protected $fillable = ['organization_id', 'employee_id', 'leave_type_id', 'year', 'entitled'];

    protected function casts(): array
    {
        return ['entitled' => 'float', 'year' => 'integer'];
    }
}
