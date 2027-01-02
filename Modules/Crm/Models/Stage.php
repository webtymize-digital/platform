<?php

namespace Modules\Crm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stage extends Model
{
    use BelongsToOrganization;

    public const KIND_OPEN = 'open';
    public const KIND_WON = 'won';
    public const KIND_LOST = 'lost';

    public const KINDS = [self::KIND_OPEN => 'Açık', self::KIND_WON => 'Kazanıldı', self::KIND_LOST => 'Kaybedildi'];

    protected $table = 'crm_stages';

    protected $guarded = ['id', 'organization_id'];

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class, 'pipeline_id');
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'stage_id');
    }

    public function isClosed(): bool
    {
        return $this->kind !== self::KIND_OPEN;
    }
}
