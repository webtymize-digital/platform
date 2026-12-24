<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Görüşme: tarih, görüşmeci, notlar ve sonuç. */
class HrmInterview extends Model
{
    use BelongsToOrganization;

    public const RESULT_LABELS = ['pending' => 'Bekliyor', 'positive' => 'Olumlu', 'negative' => 'Olumsuz'];

    protected $table = 'hrm_interviews';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(HrmApplication::class, 'application_id');
    }

    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'interviewer_id');
    }
}
