<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bir adayın bir ilana (ya da havuza) başvurusu. Aynı aday birden fazla başvuru yapabilir, her biri ayrı takip edilir. */
class HrmApplication extends Model
{
    use BelongsToOrganization;

    public const STAGES = [
        'basvuru' => 'Başvuru', 'on_degerlendirme' => 'Ön değerlendirme', 'gorusme' => 'Görüşme',
        'degerlendirme' => 'Değerlendirme', 'teklif' => 'Teklif', 'ise_alim' => 'İşe alım',
    ];

    public const OUTCOME_LABELS = ['open' => 'Süreç sürüyor', 'hired' => 'İşe alındı', 'rejected' => 'Olumsuz', 'withdrawn' => 'Adaydan vazgeçti'];

    public const OFFER_STATUS_LABELS = ['pending' => 'Yanıt bekleniyor', 'accepted' => 'Kabul etti', 'declined' => 'Reddetti'];

    protected $table = 'hrm_applications';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['applied_at' => 'date', 'closed_at' => 'date', 'offer_date' => 'date', 'offer_amount' => 'encrypted'];
    }

    protected $hidden = ['offer_amount'];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(HrmCandidate::class, 'candidate_id');
    }

    public function posting(): BelongsTo
    {
        return $this->belongsTo(HrmJobPosting::class, 'posting_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(HrmApplicationEvent::class, 'application_id')->orderBy('id');
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(HrmInterview::class, 'application_id')->orderBy('scheduled_at');
    }

    public function isOpen(): bool
    {
        return $this->outcome === 'open';
    }
}
