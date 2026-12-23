<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class HrmBenefitType extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_benefit_types';

    protected $fillable = ['organization_id', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
