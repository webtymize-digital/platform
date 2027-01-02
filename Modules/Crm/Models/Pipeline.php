<?php

namespace Modules\Crm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satış hattı: sıralı aşamalardan oluşur (ör. Görüşme → Teklif → Kazanç / Kayıp). */
class Pipeline extends Model
{
    use BelongsToOrganization;

    protected $table = 'crm_pipelines';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function stages(): HasMany
    {
        return $this->hasMany(Stage::class, 'pipeline_id')->orderBy('position')->orderBy('id');
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'pipeline_id');
    }
}
