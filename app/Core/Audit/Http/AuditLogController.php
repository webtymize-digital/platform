<?php

namespace App\Core\Audit\Http;

use App\Core\Audit\Models\AuditLog;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Firmanın işlem kayıtları: /islem-kayitlari (Sahip ve Yönetici) */
class AuditLogController
{
    public function __invoke(Request $request, CurrentOrganization $current): View
    {
        Gate::forUser($request->user('web'))->authorize('audit.view');

        $action = (string) $request->query('islem', '');

        $logs = AuditLog::query()
            ->where('organization_id', $current->id())   // RLS de aynı sınırı uygular
            ->when(array_key_exists($action, AuditLog::ACTION_LABELS), fn ($q) => $q->where('action', $action))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('core.audit.index', [
            'organization' => $current->getOrFail(),
            'logs' => $logs,
            'action' => $action,
            'actions' => array_filter(AuditLog::ACTION_LABELS, fn ($k) => ! str_starts_with($k, 'admin.') && ! str_starts_with($k, 'organization.') && ! str_starts_with($k, 'subscription.'), ARRAY_FILTER_USE_KEY),
        ]);
    }
}
