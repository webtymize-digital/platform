<?php

namespace App\Core\Tenancy;

use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use RuntimeException;

/**
 * İsteğin ait olduğu firma ve (giriş yapılmışsa) kullanıcının o firmadaki üyeliği.
 * Her istek için yeniden oluşturulur (scoped binding).
 * Sonraki adımlarda global scope ve PostgreSQL RLS bu bilgiyi kullanacak.
 */
class CurrentOrganization
{
    private ?Organization $organization = null;

    private ?Membership $membership = null;

    public function set(Organization $organization): void
    {
        $this->organization = $organization;
        $this->membership = null;
    }

    public function setMembership(Membership $membership): void
    {
        if ($membership->organization_id !== $this->organization?->getKey()) {
            throw new RuntimeException('Üyelik aktif firmaya ait değil.');
        }

        $this->membership = $membership;
    }

    public function clear(): void
    {
        $this->organization = null;
        $this->membership = null;
    }

    public function check(): bool
    {
        return $this->organization !== null;
    }

    public function get(): ?Organization
    {
        return $this->organization;
    }

    public function id(): ?int
    {
        return $this->organization?->getKey();
    }

    public function membership(): ?Membership
    {
        return $this->membership;
    }

    /** Firma yoksa hata fırlatır: firmaya ait veriye firmasız erişim asla sessizce geçmesin. */
    public function getOrFail(): Organization
    {
        return $this->organization ?? throw new RuntimeException('Aktif firma belirlenmedi.');
    }
}
