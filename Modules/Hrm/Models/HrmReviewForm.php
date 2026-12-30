<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Performans göstergeleri: bir departmanın öz ve yönetici değerlendirmesi için gösterge setleri. */
class HrmReviewForm extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_review_forms';

    protected $guarded = ['id', 'organization_id'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrmDepartment::class, 'department_id');
    }

    /** Geçerli (arşivlenmemiş) göstergeler. */
    public function items(): HasMany
    {
        return $this->hasMany(HrmReviewFormItem::class, 'form_id')->whereNull('archived_at')->orderBy('sort')->orderBy('id');
    }

    /** Arşivlenmiş olanlar dahil tüm göstergeler (geçmiş sonuçlar için). */
    public function allItems(): HasMany
    {
        return $this->hasMany(HrmReviewFormItem::class, 'form_id')->orderBy('sort')->orderBy('id');
    }

    /** Listelerde görünen ad: bağlı departmanın güncel adı. */
    public function displayName(): string
    {
        return $this->department?->name ?? $this->name;
    }

    /** Verilen değerlendirme türü için göstergeler (tür "both" olan eski göstergeler her ikisinde de geçer). */
    public function itemsFor(string $type)
    {
        return $this->items->filter(fn ($i) => in_array($i->kind, [$type, 'both'], true))->values();
    }
}
