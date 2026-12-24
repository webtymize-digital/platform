<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Değerlendirme formu: yetkinlik/soru listesi. Kullanılmış form silinmez, pasif yapılır. */
class HrmReviewForm extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_review_forms';

    protected $guarded = ['id', 'organization_id'];

    public function items(): HasMany
    {
        return $this->hasMany(HrmReviewFormItem::class, 'form_id')->orderBy('sort')->orderBy('id');
    }
}
