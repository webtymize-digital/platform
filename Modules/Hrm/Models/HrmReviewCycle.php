<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Değerlendirme dönemi. */
class HrmReviewCycle extends Model
{
    use BelongsToOrganization;

    public const STATUS_LABELS = ['draft' => 'Taslak', 'open' => 'Açık', 'closed' => 'Kapandı'];

    protected $table = 'hrm_review_cycles';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(HrmReviewForm::class, 'form_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(HrmReview::class, 'cycle_id');
    }
}
