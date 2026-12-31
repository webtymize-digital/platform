<?php

namespace App\Core\Permissions;

use App\Core\Memberships\Models\Invitation;
use App\Core\Memberships\Models\Membership;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;

/**
 * Veri izolasyonunun 2. katmanı (Policy): firma içinde kullanıcı yönetimi yetkileri.
 *
 * - Sahip ve Yönetici kullanıcıları görür, davet eder, rol değiştirir, üyeyi kapatır.
 * - Yalnızca Sahip başka birini Sahip yapabilir ya da bir Sahibe dokunabilir.
 * - Kimse kendi rolünü ya da durumunu değiştiremez; firmada her zaman en az bir aktif Sahip kalır.
 * - Kayıt başka firmaya aitse her durumda reddedilir.
 */
class MemberPolicy
{
    public function __construct(private CurrentOrganization $current) {}

    public function view(User $user): bool
    {
        return in_array($this->actor($user)?->role, [Membership::ROLE_OWNER, Membership::ROLE_ADMIN], true) || $this->isPanelManager($user);
    }

    /** Ürün adresinde (hrm., projects.) o ürünün "Yönetici"si: kullanıcıları ve ayarları o panelden yönetebilir. */
    private function isPanelManager(User $user): bool
    {
        $host = request()->attributes->get('product_host');
        $actor = $this->actor($user);

        return $host !== null && $actor !== null
            && ProductAccess::where('membership_id', $actor->id)->where('product_key', $host)->where('role', ProductAccess::ROLE_MANAGER)->exists();
    }

    public function invite(User $user, string $role): bool
    {
        if (! $this->view($user) || ! array_key_exists($role, Membership::ROLE_LABELS)) {
            return false;
        }

        return $role !== Membership::ROLE_OWNER || $this->isOwner($user);
    }

    /** Hedef üye üzerinde herhangi bir değişiklik yapılabilir mi? */
    public function manage(User $user, Membership $target): bool
    {
        $actor = $this->actor($user);

        return $this->view($user)
            && $target->organization_id === $this->current->id()
            && $target->id !== $actor->id
            && ($this->isOwner($user) || $target->role !== Membership::ROLE_OWNER);
    }

    public function updateRole(User $user, Membership $target, string $role): bool
    {
        if (! $this->manage($user, $target) || ! array_key_exists($role, Membership::ROLE_LABELS)) {
            return false;
        }

        if ($role === Membership::ROLE_OWNER && ! $this->isOwner($user)) {
            return false;
        }

        return ! ($role !== Membership::ROLE_OWNER && $this->isLastActiveOwner($target));
    }

    public function toggleStatus(User $user, Membership $target): bool
    {
        return $this->manage($user, $target)
            && ! ($target->isActive() && $this->isLastActiveOwner($target));
    }

    /** Üyeyi firmadan tamamen kaldırma: durum değiştirmeyle aynı sınırlar (kendini ve son aktif Sahibi silemez). */
    public function delete(User $user, Membership $target): bool
    {
        return $this->manage($user, $target) && ! $this->isLastActiveOwner($target);
    }

    /** Ürün erişimleri: Sahip ve Yönetici kendi erişimlerini de düzenleyebilir; Sahiplerinkini yalnızca Sahip. */
    public function manageProducts(User $user, Membership $target): bool
    {
        if (! $this->view($user) || $target->organization_id !== $this->current->id()) {
            return false;
        }

        return $target->id === $this->actor($user)->id
            || $this->isOwner($user)
            || $target->role !== Membership::ROLE_OWNER;
    }

    /** Yalnızca Sahip (ör. firma adını değiştirme). */
    public function owner(User $user): bool
    {
        return $this->isOwner($user);
    }

    public function manageInvitation(User $user, Invitation $invitation): bool
    {
        return $this->view($user)
            && $invitation->organization_id === $this->current->id()
            && ($this->isOwner($user) || $invitation->role !== Membership::ROLE_OWNER);
    }

    private function actor(User $user): ?Membership
    {
        $membership = $this->current->membership();

        return $membership && $membership->user_id === $user->id && $membership->isActive() ? $membership : null;
    }

    private function isOwner(User $user): bool
    {
        return $this->actor($user)?->role === Membership::ROLE_OWNER;
    }

    private function isLastActiveOwner(Membership $target): bool
    {
        if ($target->role !== Membership::ROLE_OWNER || ! $target->isActive()) {
            return false;
        }

        return Membership::where('role', Membership::ROLE_OWNER)
            ->where('status', Membership::STATUS_ACTIVE)
            ->where('id', '!=', $target->id)
            ->doesntExist();
    }
}
