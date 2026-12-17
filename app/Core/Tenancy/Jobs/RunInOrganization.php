<?php

namespace App\Core\Tenancy\Jobs;

use App\Core\Organizations\Models\Organization;
use Closure;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Kuyruk işi ara katmanı: işi kendi firmasının bağlamında çalıştırır.
 * Firma askıya alınmış ya da silinmişse iş çalıştırılmaz.
 */
class RunInOrganization
{
    public function handle(object $job, Closure $next): mixed
    {
        $organizationId = $job->organizationId ?? null;

        if (! $organizationId) {
            throw new RuntimeException(get_class($job).': firma bilgisi olmadan çalıştırılamaz.');
        }

        $organization = Organization::find($organizationId);

        if (! $organization || ! $organization->isActive()) {
            Log::info('Kuyruk işi atlandı: firma yok ya da askıda', ['job' => get_class($job), 'organization_id' => $organizationId]);

            return null;
        }

        return app(\App\Core\Tenancy\OrganizationRunner::class)->run($organization, fn () => $next($job));
    }
}
