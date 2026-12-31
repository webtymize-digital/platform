<?php

namespace Modules\Hrm\Support;

use App\Core\Memberships\Models\Membership;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Tenancy\CurrentOrganization;
use Modules\Hrm\Models\HrmRole;
use Modules\Hrm\Models\HrmRoleAssignment;

/**
 * Giriş yapan kullanıcının İK yetkileri (firma bağlamında, istek başına bir kez hesaplanır).
 *
 * Kurallar:
 *  - Firma Sahibi ve Yöneticisi her zaman “İşletme yöneticisi”dir (kendini kilitleyemez).
 *  - Diğer kullanıcılar: atanmış İK rollerinin birleşimi. Rol atanmamışsa Core ürün rolünden varsayılan:
 *      manager → İK yöneticisi, staff/viewer → Personel.
 *  - Kapalı modülün yetkileri geçersizdir.
 *  - Kapsam (tüm personel / departman / kendisi): rollerin en genişi.
 */
class HrmAccess
{
    private const SCOPE_ORDER = ['self' => 0, 'department' => 1, 'all' => 2];

    private ?array $resolved = null;

    public function __construct(private CurrentOrganization $current, private HrmSettings $settings) {}

    public function isAdmin(): bool
    {
        return $this->resolve()['admin'];
    }

    public function can(string $permission): bool
    {
        if (! array_key_exists($permission, Catalog::permissions())) {
            return false;
        }

        $module = Catalog::moduleOf($permission);

        if ($module !== null && ! $this->settings->moduleEnabled($module)) {
            return false;
        }

        $r = $this->resolve();

        return $r['admin'] || in_array($permission, $r['permissions'], true);
    }

    /** Kayıt kapsamı: all | department | self */
    public function scope(): string
    {
        return $this->resolve()['scope'];
    }

    /** Kullanıcının görebileceği (açık ve yetkili) modüller */
    public function visibleModules(): array
    {
        return array_values(array_filter(
            $this->settings->enabledModules(),
            fn ($m) => $this->can("{$m}.view"),
        ));
    }

    /** @return array<int,string> kullanıcının geçerli yetkileri */
    public function permissions(): array
    {
        $r = $this->resolve();

        return $r['admin'] ? Catalog::permissionKeys() : $r['permissions'];
    }

    public function forget(): void
    {
        $this->resolved = null;
    }

    private function resolve(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $none = ['admin' => false, 'permissions' => [], 'scope' => 'self'];
        $membership = $this->current->membership();

        if (! $membership || ! $membership->isActive()) {
            return $this->resolved = $none;
        }

        // Hesap sahibi bu panelde "Kullanıcı" seçtiyse yönetici yetkileri uygulanmaz (firma sahipliği ve kullanıcı yönetimi yine ona aittir)
        $ownerAsUser = $membership->role === Membership::ROLE_OWNER
            && ProductAccess::where('membership_id', $membership->id)->where('product_key', 'hrm')->value('role') === ProductAccess::ROLE_STAFF;

        if (! $ownerAsUser && in_array($membership->role, [Membership::ROLE_OWNER, Membership::ROLE_ADMIN], true)) {
            return $this->resolved = ['admin' => true, 'permissions' => Catalog::permissionKeys(), 'scope' => 'all'];
        }

        $roles = HrmRole::whereIn('id', HrmRoleAssignment::where('membership_id', $membership->id)->select('hrm_role_id'))->get();

        if ($roles->isEmpty()) {
            $productRole = ProductAccess::where('membership_id', $membership->id)->where('product_key', 'hrm')->value('role');
            $fallback = $productRole === ProductAccess::ROLE_MANAGER ? 'ik_yoneticisi' : 'personel';
            $roles = HrmRole::where('system_key', $fallback)->get();
        }

        if ($roles->contains(fn (HrmRole $r) => $r->system_key === Catalog::ADMIN_ROLE)) {
            return $this->resolved = ['admin' => true, 'permissions' => Catalog::permissionKeys(), 'scope' => 'all'];
        }

        $scope = 'self';
        foreach ($roles as $role) {
            if ((self::SCOPE_ORDER[$role->scope] ?? 0) > self::SCOPE_ORDER[$scope]) {
                $scope = $role->scope;
            }
        }

        return $this->resolved = [
            'admin' => false,
            'permissions' => array_values(array_unique($roles->flatMap(fn (HrmRole $r) => $r->permissions ?? [])->all())),
            'scope' => $scope,
        ];
    }
}
