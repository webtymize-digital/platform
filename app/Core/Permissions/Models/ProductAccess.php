<?php

namespace App\Core\Permissions\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bir üyenin bir üründeki erişimi ve ürün rolü. */
class ProductAccess extends Model
{
    use BelongsToOrganization;

    protected $table = 'product_access';

    public const ROLE_MANAGER = 'manager';
    public const ROLE_STAFF = 'staff';
    public const ROLE_VIEWER = 'viewer';

    public const ROLE_LABELS = [
        self::ROLE_MANAGER => 'Yönetici',
        self::ROLE_STAFF => 'Personel',
        self::ROLE_VIEWER => 'Görüntüleyici',
    ];

    /** HRM ekranlarında gösterilen iki rol (Orange'daki Admin / ESS gibi). Görüntüleyici, Kullanıcı ile aynı yetkiyi verdiği için gösterilmez. */
    public const HRM_LABELS = [
        self::ROLE_MANAGER => 'Yönetici',
        self::ROLE_STAFF => 'Kullanıcı',
    ];

    /** Kayıtlı rolü HRM ekranındaki karşılığına çevirir (eski Görüntüleyici = Kullanıcı). */
    public static function hrmRole(?string $role): ?string
    {
        return $role === self::ROLE_VIEWER ? self::ROLE_STAFF : $role;
    }

    protected $fillable = ['organization_id', 'membership_id', 'product_key', 'role'];

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
