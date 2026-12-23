<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Hrm\Support\Catalog;

/** İK rolü: yetki listesi ve kayıt kapsamı (tüm personel / kendi departmanı / yalnızca kendisi). */
class HrmRole extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_roles';

    protected $fillable = ['organization_id', 'system_key', 'name', 'scope', 'permissions'];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(HrmRoleAssignment::class);
    }

    public function isSystem(): bool
    {
        return $this->system_key !== null;
    }

    /** İşletme yöneticisi rolü kilitlidir: yetkileri değiştirilemez, silinemez. */
    public function isLocked(): bool
    {
        return $this->system_key === Catalog::ADMIN_ROLE;
    }
}
