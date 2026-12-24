<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Eğitim: tarih, süre, eğitmen, durum. Kayıtlar silinmez, iptal edilir (katılım geçmişi korunur). */
class HrmTraining extends Model
{
    use BelongsToOrganization;

    public const STATUS_LABELS = ['planned' => 'Planlandı', 'completed' => 'Tamamlandı', 'cancelled' => 'İptal edildi'];

    protected $table = 'hrm_trainings';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'duration_hours' => 'decimal:1', 'is_mandatory' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(HrmTrainingCategory::class, 'category_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(HrmTrainingParticipant::class, 'training_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(HrmTrainingFile::class, 'training_id');
    }

    public function surveys(): HasMany
    {
        return $this->hasMany(HrmTrainingSurvey::class, 'training_id');
    }

    public function hours(): string
    {
        return $this->duration_hours === null ? '' : rtrim(rtrim(number_format((float) $this->duration_hours, 1, ',', '.'), '0'), ',');
    }
}
