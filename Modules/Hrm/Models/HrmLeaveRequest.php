<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrmLeaveRequest extends Model
{
    use BelongsToOrganization;

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::PENDING => 'Onay bekliyor',
        self::APPROVED => 'Onaylandı',
        self::REJECTED => 'Reddedildi',
        self::CANCELLED => 'İptal edildi',
    ];

    public const DAY_PARTS = ['full' => 'Tam gün', 'morning' => 'Yarım gün (öğleden önce)', 'afternoon' => 'Yarım gün (öğleden sonra)', 'hours' => 'Saat aralığı'];

    protected $table = 'hrm_leave_requests';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'days' => 'float', 'decided_at' => 'datetime'];
    }

    /** "13:00-15:00" gibi; saatli değilse null. */
    public function timeRange(): ?string
    {
        return $this->day_part === 'hours' && $this->start_time && $this->end_time ? $this->start_time.'-'.$this->end_time : null;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(HrmLeaveType::class, 'leave_type_id');
    }
}
