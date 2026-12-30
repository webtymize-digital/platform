<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Değerlendirme formundaki bir maddenin puanı (0-100). */
class HrmReviewAnswer extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $table = 'hrm_review_answers';

    protected $guarded = ['id', 'organization_id'];
}
