<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ücret kaydı (ücret geçmişinin bir satırı). Tutarlar veritabanında şifreli durur. */
class HrmSalary extends Model
{
    use BelongsToOrganization;

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    public const STATUS_LABELS = [self::PENDING => 'Onay bekliyor', self::APPROVED => 'Onaylandı', self::REJECTED => 'Reddedildi'];

    public const PERIODS = ['aylik' => 'Aylık', 'gunluk' => 'Günlük', 'saatlik' => 'Saatlik'];

    protected $table = 'hrm_salaries';

    protected $guarded = ['id', 'organization_id'];

    protected $hidden = ['gross', 'net'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'gross' => 'encrypted', 'net' => 'encrypted', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }

    public function grossValue(): float
    {
        return (float) $this->gross;
    }

    public function netValue(): ?float
    {
        return $this->net === null || $this->net === '' ? null : (float) $this->net;
    }
}
