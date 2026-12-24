<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Giriş/çıkış kaydındaki her değişiklik (kim, ne zaman, eski ve yeni saat, gerekçe). Silinmez. */
class HrmTimeEntryLog extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $table = 'hrm_time_entry_logs';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
