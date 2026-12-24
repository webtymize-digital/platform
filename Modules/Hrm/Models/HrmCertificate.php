<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sertifika kaydı: geçerlilik tarihi, yenileme hatırlatması. Yenilenen kayıt silinmez, "yenilendi" olarak işaretlenir. */
class HrmCertificate extends Model
{
    use BelongsToOrganization;

    public const STATE_LABELS = ['valid' => 'Geçerli', 'no_expiry' => 'Süresiz', 'expiring' => 'Süresi yaklaşıyor', 'expired' => 'Süresi doldu', 'superseded' => 'Yenilendi'];

    protected $table = 'hrm_certificates';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'valid_until' => 'date', 'superseded_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }

    public function training(): BelongsTo
    {
        return $this->belongsTo(HrmTraining::class, 'training_id');
    }

    public function state(int $days): string
    {
        if ($this->superseded_at) {
            return 'superseded';
        }
        if (! $this->valid_until) {
            return 'no_expiry';
        }
        if ($this->valid_until->lt(today())) {
            return 'expired';
        }

        return $this->valid_until->lte(today()->addDays($days)) ? 'expiring' : 'valid';
    }
}
