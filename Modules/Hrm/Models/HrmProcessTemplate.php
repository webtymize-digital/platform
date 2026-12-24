<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** İşe başlama / ayrılma görev şablonu. Süreç başlarken görevler şablondan kopyalanır; şablon sonra değişse de eski süreçler etkilenmez. */
class HrmProcessTemplate extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_process_templates';

    protected $fillable = ['organization_id', 'kind', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(HrmProcessTemplateItem::class, 'template_id')->orderBy('sort')->orderBy('id');
    }
}
