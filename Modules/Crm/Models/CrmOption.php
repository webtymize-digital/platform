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

    public const TYPE_LEAD_SOURCE = 'lead_source';
    public const TYPE_LEAD_STATUS = 'lead_status';

    public const TYPES = [
        self::TYPE_COMPANY_CATEGORY => 'Şirket kategorileri',
        self::TYPE_SECTOR => 'Sektörler',
        self::TYPE_LEAD_SOURCE => 'Potansiyel kaynakları',
        self::TYPE_LEAD_STATUS => 'Potansiyel durumları',
    ];

    public const FLAG_CONVERTED = 'converted';
    public const FLAG_DEAD = 'dead';

    protected $table = 'crm_options';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
