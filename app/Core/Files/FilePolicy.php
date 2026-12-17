<?php

namespace App\Core\Files;

use App\Core\Files\Models\StoredFile;
use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;

/**
 * Dosya yetkileri. Başka firmanın dosyası her durumda reddedilir.
 *  İndirme: Sahip/Yönetici, dosyayı yükleyen ya da dosyanın bağlı olduğu kaydın modül kuralı izin verirse.
 *  Silme:   Sahip/Yönetici ya da dosyayı yükleyen.
 */
class FilePolicy
{
    public function __construct(private CurrentOrganization $current) {}

    public function download(User $user, StoredFile $file): bool
    {
        if (! $this->sameOrganization($user, $file)) {
            return false;
        }

        if ($this->isManager($user) || $file->uploaded_by_user_id === $user->id) {
            return true;
        }

        $rule = FileStorage::ownerRule($file->owner_type);

        return $rule !== null && $rule($user, $file) === true;
    }

    public function delete(User $user, StoredFile $file): bool
    {
        return $this->sameOrganization($user, $file)
            && ($this->isManager($user) || $file->uploaded_by_user_id === $user->id);
    }

    private function sameOrganization(User $user, StoredFile $file): bool
    {
        $membership = $this->current->membership();

        return $membership !== null
            && $membership->user_id === $user->id
            && $membership->isActive()
            && $file->organization_id === $this->current->id();
    }

    private function isManager(User $user): bool
    {
        return in_array($this->current->membership()?->role, [Membership::ROLE_OWNER, Membership::ROLE_ADMIN], true);
    }
}
