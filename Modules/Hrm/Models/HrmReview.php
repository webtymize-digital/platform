<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bir kişinin bir dönemdeki değerlendirmesi: öz ya da yönetici tarafından. */
class HrmReview extends Model
{
    use BelongsToOrganization;

    public const TYPES = ['self' => 'Öz değerlendirme', 'manager' => 'Yönetici değerlendirmesi'];

    /** Bir çalışanın, aktif dönemlerde henüz göndermediği değerlendirme sayısı. */
    public static function pendingCountFor(int $employeeId): int
    {
        return static::where('reviewer_id', $employeeId)->where('status', 'pending')
            ->whereIn('type', array_keys(self::TYPES))
            ->whereIn('cycle_id', HrmReviewCycle::where('status', 'open')->select('id'))
            ->count();
    }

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
