<?php

namespace Modules\Crm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Ayarlardan yönetilen liste değeri (şirket kategorisi, sektör…). */
class CrmOption extends Model
{
    use BelongsToOrganization;

    public const TYPE_COMPANY_CATEGORY = 'company_category';
    public const TYPE_SECTOR = 'sector';

    public const TYPES = [
        self::TYPE_COMPANY_CATEGORY => 'Şirket kategorileri',
        self::TYPE_SECTOR => 'Sektörler',
    ];

    protected $table = 'crm_options';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
