<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Formdaki bir yetkinlik / soru. */
class HrmReviewFormItem extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $table = 'hrm_review_form_items';

    protected $guarded = ['id', 'organization_id'];
}
