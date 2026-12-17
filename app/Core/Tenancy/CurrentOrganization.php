<?php

namespace App\Core\Tenancy;

use App\Core\Organizations\Models\Organization;
use RuntimeException;

/**
 * İsteğin ait olduğu firma. Her istek için yeniden oluşturulur (scoped binding).
 * Sonraki adımlarda global scope ve PostgreSQL RLS bu bilgiyi kullanacak.
 */
class CurrentOrganization
{
    private ?Organization $organization = null;

    public function set(Organization $organization): void
    {
        $this->organization = $organization;
    }

    public function clear(): void
    {
        $this->organization = null;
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

    /** Firma yoksa hata fırlatır: firmaya ait veriye firmasız erişim asla sessizce geçmesin. */
    public function getOrFail(): Organization
    {
        return $this->organization ?? throw new RuntimeException('Aktif firma belirlenmedi.');
    }
}
