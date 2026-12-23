<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Personelin geçmiş değişikliği (departman, pozisyon, yönetici…). Eski kayıtlar silinmez. */
class HrmEmployeeHistory extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    public const FIELD_LABELS = [
        'department' => 'Departman',
        'position' => 'Pozisyon',
        'job_title' => 'İş unvanı',
        'branch' => 'Şube',
        'manager' => 'Yönetici',
        'employment_type' => 'Çalışma türü',
        'status' => 'Çalışma durumu',
    ];

    protected $table = 'hrm_employee_histories';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'created_at' => 'datetime'];
    }
}
