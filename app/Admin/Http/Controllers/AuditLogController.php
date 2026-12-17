<?php

namespace App\Admin\Http\Controllers;

use App\Core\Audit\Models\AuditLog;
use App\Core\Organizations\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Panel: tüm işlem kayıtları (panel işlemleri + tüm firmaların kayıtları). */
class AuditLogController
{
    public function __invoke(Request $request): View
    {
        $organizationId = $request->integer('firma') ?: null;
        $action = (string) $request->query('islem', '');

        $logs = AuditLog::query()
            ->when($request->query('firma') === 'panel', fn ($q) => $q->whereNull('organization_id'))
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->when(array_key_exists($action, AuditLog::ACTION_LABELS), fn ($q) => $q->where('action', $action))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'organizations' => Organization::orderBy('name')->pluck('name', 'id'),
            'firma' => (string) $request->query('firma', ''),
            'action' => $action,
            'actions' => AuditLog::ACTION_LABELS,
        ]);
    }
}
