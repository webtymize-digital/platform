<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrmEmployeeBenefit extends Model
{
    use BelongsToOrganization;

    public const PERIODS = ['aylik' => 'Aylık', 'yillik' => 'Yıllık', 'tek_sefer' => 'Tek seferlik'];

    protected $table = 'hrm_employee_benefits';

    protected $guarded = ['id', 'organization_id'];

    protected $hidden = ['amount'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'amount' => 'encrypted'];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(HrmBenefitType::class, 'benefit_type_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }

    public function isActive(): bool
    {
        return $this->starts_on->lte(today()) && ($this->ends_on === null || $this->ends_on->gte(today()));
    }
}
