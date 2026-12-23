<?php

namespace Modules\Hrm\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrmRoleAssignment extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_role_assignments';

    protected $fillable = ['organization_id', 'membership_id', 'hrm_role_id'];

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(HrmRole::class, 'hrm_role_id');
    }
}
