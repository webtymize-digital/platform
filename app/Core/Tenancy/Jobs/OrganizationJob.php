<?php

namespace App\Core\Tenancy\Jobs;

use App\Core\Tenancy\CurrentOrganization;
use RuntimeException;

/**
 * Firmaya ait her kuyruk işi bu trait'i kullanır.
 *
 * İş oluşturulurken aktif firma işin içine yazılır; iş çalışmadan önce RunInOrganization
 * aynı firmanın bağlamını (global scope + RLS) kurar, iş bitince temizler.
 *
 *   class SendWeeklyReport implements ShouldQueue {
 *       use Queueable, OrganizationJob;
 *       public function __construct() { $this->captureOrganization(); }
 *   }
 */
trait OrganizationJob
{
    public ?int $organizationId = null;

    /** Aktif firmayı (ya da verilen firmayı) işe yazar. Firma yoksa hata: firmasız iş kuyruğa giremez. */
    protected function captureOrganization(?int $organizationId = null): void
    {
        $this->organizationId = $organizationId
            ?? app(CurrentOrganization::class)->id()
            ?? throw new RuntimeException('Kuyruk işi aktif firma olmadan oluşturulamaz.');
    }

    public function middleware(): array
    {
        return [new RunInOrganization];
    }
}
