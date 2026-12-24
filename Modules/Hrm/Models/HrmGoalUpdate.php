<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Hedef ilerleme kaydı. Silinmez. */
class HrmGoalUpdate extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $table = 'hrm_goal_updates';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'value' => 'float'];
    }
}
