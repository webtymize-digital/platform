<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bir kişinin bir dönemdeki değerlendirmesi: öz, yönetici, ekip arkadaşı ya da ast tarafından. */
class HrmReview extends Model
{
    use BelongsToOrganization;

    public const TYPES = ['self' => 'Öz değerlendirme', 'manager' => 'Yönetici değerlendirmesi', 'peer' => 'Ekip arkadaşı', 'subordinate' => 'Ast değerlendirmesi'];

    protected $table = 'hrm_reviews';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'score' => 'float'];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(HrmReviewCycle::class, 'cycle_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'reviewer_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(HrmReviewAnswer::class, 'review_id');
    }
}
