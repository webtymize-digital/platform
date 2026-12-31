<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\Models\AuditLog;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\View\View;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Support\HrmSettings;

/** Organizasyon şeması ve değişiklik geçmişi (modül içi özellikler: sema, gecmis). */
class OrganizationController
{
    public function __construct(private CurrentOrganization $current, private HrmSettings $settings) {}

    public function chart(): View
    {
        abort_unless($this->settings->featureEnabled('organizasyon', 'sema'), 404);

        // Şemada yalnızca aktif departmanlar görünür; üst departmanı pasif olanlar en üste alınır.
        $tree = HrmDepartment::tree()->filter(fn ($d) => $d->is_active)->values();
        $activeIds = $tree->pluck('id')->all();
        foreach ($tree as $d) {
            if ($d->parent_id !== null && ! in_array($d->parent_id, $activeIds, true)) {
                $d->setAttribute('parent_id', null);
            }
        }

        return view('hrm::organizasyon.chart', ['tree' => $tree]);
    }

    public function history(): View
    {
        abort_unless($this->settings->featureEnabled('organizasyon', 'gecmis'), 404);

        $logs = AuditLog::where('organization_id', $this->current->id())
            ->where('action', 'hrm.org_changed')
            ->latest('id')
            ->paginate(30);

        return view('hrm::organizasyon.history', ['logs' => $logs]);
    }
}
