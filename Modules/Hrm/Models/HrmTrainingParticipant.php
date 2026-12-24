<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Eğitime atanan personel: katılım ve tamamlama durumu. */
class HrmTrainingParticipant extends Model
{
    use BelongsToOrganization;

    public const ATTENDANCE_LABELS = ['pending' => 'Bekliyor', 'attended' => 'Katıldı', 'absent' => 'Katılmadı'];

    protected $table = 'hrm_training_participants';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['completed' => 'boolean', 'completed_at' => 'datetime'];
    }

    public function training(): BelongsTo
    {
        return $this->belongsTo(HrmTraining::class, 'training_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }
}
