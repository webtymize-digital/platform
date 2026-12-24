<?php

namespace Modules\Hrm\Support;

use App\Core\Tenancy\CurrentOrganization;
use Modules\Hrm\Models\HrmApiKey;

/**
 * API anahtarı için yetki görünümü (ReportEngine'in beklediği HrmAccess yerine geçer).
 * Kullanıcı yoktur: anahtar "rapor" kapsamına sahipse, açık modüllerin görüntüleme yetkisi vardır;
 * düzenleme ve yönetim yetkisi hiçbir zaman yoktur (örn. değerlendirme puanı raporlara girmez).
 */
class ApiAccess extends HrmAccess
{
    public function __construct(CurrentOrganization $current, private HrmSettings $apiSettings, private HrmApiKey $key)
    {
        parent::__construct($current, $apiSettings);
    }

    public function isAdmin(): bool
    {
        return false;
    }

    public function scope(): string
    {
        return 'all';
    }

    public function can(string $permission): bool
    {
        if (! $this->key->hasScope('rapor') || ! str_ends_with($permission, '.view')) {
            return false;
        }

        $module = substr($permission, 0, -5);

        return $this->apiSettings->moduleEnabled($module);
    }
}
