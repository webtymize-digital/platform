<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** İzin türü (yıllık, mazeret, raporlu…). Silinmez; kullanımdaysa pasif yapılır. */
class HrmLeaveType extends Model
{
    use BelongsToOrganization;

    public const ACCRUALS = [
        'unlimited' => 'Sınırsız (bakiye tutulmaz)',
        'fixed' => 'Yıllık sabit hak',
        'seniority' => 'Kıdeme göre hak',
    ];

    protected $table = 'hrm_leave_types';

    protected $fillable = ['organization_id', 'name', 'is_paid', 'accrual', 'annual_days', 'seniority_tiers', 'is_active'];

    protected function casts(): array
    {
        return ['is_paid' => 'boolean', 'is_active' => 'boolean', 'annual_days' => 'float', 'seniority_tiers' => 'array'];
    }

    /** Bakiyesi tutulan (sınırlı) tür mü? */
    public function isLimited(): bool
    {
        return $this->accrual === 'seniority' || ($this->accrual === 'fixed' && $this->annual_days !== null);
    }
}
