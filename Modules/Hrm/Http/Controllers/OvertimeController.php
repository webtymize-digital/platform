<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmOvertimeRequest;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;

/** Fazla mesai talebi ve onayı (özellik: fazla_mesai). Kendi talebini yalnızca yönetici (admin) onaylayabilir. */
class OvertimeController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->featureOn();
        $status = (string) $request->query('durum', 'all');
        $status = array_key_exists($status, HrmOvertimeRequest::STATUS_LABELS) ? $status : 'all';

        $query = $this->requests()->with('employee')->orderByDesc('work_date')->orderByDesc('id');
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $rows = $query->paginate(25)->withQueryString();
        $canApprove = $this->access->can('devam.approve');
        $ownId = $this->scope->own()?->id;
        foreach ($rows as $r) {
            $r->can_decide = $canApprove && $r->status === 'pending' && ($r->employee_id !== $ownId || $this->access->isAdmin());
        }

        return view('hrm::devam.overtime', [
            'rows' => $rows, 'status' => $status,
            'canCreate' => $this->access->can('devam.create'),
            'employees' => $this->access->can('devam.create') ? $this->scope->query()->where('status', 'active')->orderBy('first_name')->orderBy('last_name')->limit(1500)->get() : collect(),
            'ownId' => $ownId,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->featureOn();
        $this->allow($request, 'devam.create');

        $data = $request->validate([
            'employee_id' => ['required', 'integer'], 'work_date' => ['required', 'date'],
            'minutes' => ['required', 'integer', 'between:15,720'], 'reason' => ['nullable', 'string', 'max:255'],
        ], ['employee_id.required' => 'Personel seçin.', 'work_date.required' => 'Tarih gerekli.', 'minutes.required' => 'Süreyi dakika olarak girin.', 'minutes.between' => 'Süre 15 ile 720 dakika arasında olmalı.']);

        $employee = $this->scope->query()->where('status', 'active')->find((int) $data['employee_id']);
        if (! $employee) {
            throw ValidationException::withMessages(['employee_id' => 'Bu personel için talep açamazsınız.']);
        }

        $r = HrmOvertimeRequest::create([
            'employee_id' => $employee->id, 'work_date' => $data['work_date'], 'minutes' => (int) $data['minutes'],
            'reason' => $data['reason'] ?? null, 'status' => 'pending', 'requested_by_user_id' => $request->user('web')->id,
        ]);
        $this->audit->tenant('hrm.leave_changed', "{$employee->fullName()} için fazla mesai talebi açıldı ({$r->work_date->format('d.m.Y')}, {$r->minutes} dk).", $r, ['tur' => 'fazla_mesai']);

        return back()->with('status', 'Fazla mesai talebi oluşturuldu, onay bekliyor.');
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        return $this->decide($request, $id, 'approved');
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        return $this->decide($request, $id, 'rejected');
    }

    private function decide(Request $request, int $id, string $to): RedirectResponse
    {
        $this->featureOn();
        $this->allow($request, 'devam.approve');
        $r = $this->requests()->findOrFail($id)->load('employee');

        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['overtime' => 'Bu talep zaten sonuçlanmış.']);
        }
        if ($r->employee_id === $this->scope->own()?->id && ! $this->access->isAdmin()) {
            throw ValidationException::withMessages(['overtime' => 'Kendi talebinizi yalnızca yönetici onaylayabilir.']);
        }

        $note = $request->validate(['decision_note' => $to === 'rejected' ? ['required', 'string', 'max:255'] : ['nullable', 'string', 'max:255']], ['decision_note.required' => 'Ret gerekçesi yazın.'])['decision_note'] ?? null;
        $r->update(['status' => $to, 'decided_by_user_id' => $request->user('web')->id, 'decided_at' => now(), 'decision_note' => $note]);
        $this->audit->tenant('hrm.leave_changed', "{$r->employee->fullName()} fazla mesai talebi ".($to === 'approved' ? 'onaylandı' : 'reddedildi').'.', $r, ['tur' => 'fazla_mesai', 'durum' => $to]);

        return back()->with('status', $to === 'approved' ? 'Talep onaylandı.' : 'Talep reddedildi.');
    }

    private function requests(): Builder
    {
        return HrmOvertimeRequest::query()->whereIn('employee_id', $this->scope->query()->select('id'));
    }

    private function featureOn(): void
    {
        abort_unless($this->settings->featureEnabled('devam', 'fazla_mesai'), 404);
    }
}
