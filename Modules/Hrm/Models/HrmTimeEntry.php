<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Giriş/çıkış kaydı. Web'den gelenler doğrudan onaylıdır; elle girilen ya da düzeltilenler yönetici onayı bekleyebilir. */
class HrmTimeEntry extends Model
{
    use BelongsToOrganization;

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    public const STATUS_LABELS = [self::PENDING => 'Onay bekliyor', self::APPROVED => 'Onaylı', self::REJECTED => 'Reddedildi'];

    protected $table = 'hrm_time_entries';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'clock_in' => 'datetime', 'clock_out' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(HrmTimeEntryLog::class, 'entry_id')->orderBy('id');
    }

    public function minutes(): ?int
    {
        return $this->clock_out ? (int) $this->clock_in->diffInMinutes($this->clock_out) : null;
    }
}
