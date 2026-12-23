<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Belge erişim geçmişi: kim, hangi belgeyi, ne zaman yükledi/indirdi/sildi. */
class HrmDocumentAccess extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    public const ACTIONS = ['upload' => 'Yükledi', 'download' => 'İndirdi', 'version' => 'Yeni sürüm yükledi', 'delete' => 'Sildi'];

    protected $table = 'hrm_document_accesses';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
