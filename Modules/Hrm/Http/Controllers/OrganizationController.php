<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\Models\AuditLog;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\View\View;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;

/** Organizasyon şeması ve değişiklik geçmişi (modül içi özellikler: sema, gecmis). */
class OrganizationController
{
    public function __construct(private CurrentOrganization $current, private HrmSettings $settings, private HrmAccess $access, private EmployeeAccess $scope) {}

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

        // Departman > kişi akışı: her aktif departmanın aktif personeli (yalnızca ad; kişinin görme kapsamına göre)
        $canSee = $this->access->can('personel.view');
        $people = $canSee
            ? $this->scope->query()->whereNull('archived_at')->where('status', 'active')->whereIn('department_id', $activeIds)
                ->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'department_id'])->groupBy('department_id')
            : collect();

        return view('hrm::organizasyon.chart', ['tree' => $tree, 'people' => $people, 'canSee' => $canSee]);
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
