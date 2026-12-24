<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmGoal;
use Modules\Hrm\Models\HrmGoalUpdate;
use Modules\Hrm\Models\HrmReviewCycle;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;

/**
 * Modül 8: hedef yönetimi (özellik: hedef). Rota: /ik/performans/hedefler
 *
 *  - Personel hedefleri kapsamdaki kişiler için görülür; departman hedefleri kendi departmanı (tüm kapsamda hepsi) için görülür.
 *  - Çalışan kendi hedefini oluşturabilir; onay yetkisi olan başka biri onaylayana kadar "onay bekliyor" kalır. Kendi hedefini yalnızca yönetici onaylar.
 *  - Departman hedefi koymak ve iptal etmek için yönetim (tüm kapsam + güncelleme) yetkisi gerekir.
 *  - İlerleme kayıtları silinmez; hedef tamamlanma oranı güncel değer / hedef değerdir.
 */
class GoalController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');

        $status = (string) $request->query('durum', 'all');
        $status = array_key_exists($status, HrmGoal::STATUS_LABELS) ? $status : 'all';
        $kind = (string) $request->query('tur', 'all');
        $kind = in_array($kind, ['employee', 'department'], true) ? $kind : 'all';
        $cycleId = (int) $request->query('donem', 0);

        $query = $this->goals()->with(['employee', 'department']);
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if ($kind !== 'all') {
            $query->where('scope_type', $kind);
        }
        if ($cycleId > 0) {
            $query->where('cycle_id', $cycleId);
        }

        $goals = $query->orderByRaw("case status when 'pending' then 0 when 'active' then 1 else 2 end")->orderBy('due_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $canApprove = $this->access->can('performans.approve');
        $ownId = $this->scope->own()?->id;
        foreach ($goals as $g) {
            $g->can_decide = $canApprove && $g->status === 'pending' && ($g->employee_id !== $ownId || $this->access->isAdmin()) && ($g->scope_type === 'employee');
        }

        return view('hrm::performans.goals', [
            'goals' => $goals, 'filters' => ['status' => $status, 'kind' => $kind, 'cycle' => $cycleId],
            'cycles' => HrmReviewCycle::orderByDesc('id')->limit(50)->get(['id', 'name']),
            'canCreate' => $this->access->can('performans.create'),
            'pendingCount' => $canApprove ? $this->goals()->where('status', 'pending')->where('scope_type', 'employee')->count() : 0,
        ]);
    }

    public function create(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'performans.create');

        return view('hrm::performans.goal-form', [
            'employees' => $this->scope->query()->where('status', 'active')->orderBy('first_name')->orderBy('last_name')->limit(1500)->get(),
            'departments' => $this->manage() ? HrmDepartment::where('is_active', true)->orderBy('name')->get() : collect(),
            'cycles' => HrmReviewCycle::whereIn('status', ['draft', 'open'])->orderByDesc('id')->get(['id', 'name']),
            'ownId' => $this->scope->own()?->id,
            'canDepartment' => $this->manage(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'performans.create');

        $data = $request->validate([
            'scope_type' => ['required', Rule::in(['employee', 'department'])],
            'employee_id' => ['nullable', 'integer'], 'department_id' => ['nullable', 'integer'], 'cycle_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:3000'],
            'unit' => ['nullable', 'string', 'max:20'], 'target_value' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'current_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'], 'due_date' => ['nullable', 'date'],
        ], ['title.required' => 'Hedef başlığı gerekli.', 'target_value.required' => 'Hedef değeri gerekli.', 'target_value.gt' => 'Hedef değeri sıfırdan büyük olmalı.']);

        $employee = null;
        $status = 'active';

        if ($data['scope_type'] === 'department') {
            if (! $this->manage()) {
                abort(403, 'Departman hedefi için yönetim yetkisi gerekir.');
            }
            $department = HrmDepartment::find((int) ($data['department_id'] ?? 0));
            if (! $department) {
                throw ValidationException::withMessages(['department_id' => 'Departman seçin.']);
            }
        } else {
            $employee = $this->scope->query()->where('status', 'active')->find((int) ($data['employee_id'] ?? 0));
            if (! $employee) {
                throw ValidationException::withMessages(['employee_id' => 'Bu personel için hedef koyamazsınız.']);
            }
            $canApprove = $this->access->can('performans.approve') && ($employee->id !== $this->scope->own()?->id || $this->access->isAdmin());
            $status = $canApprove ? 'active' : 'pending';
        }

        if (! empty($data['cycle_id']) && ! HrmReviewCycle::whereKey($data['cycle_id'])->exists()) {
            throw ValidationException::withMessages(['cycle_id' => 'Geçerli bir dönem seçin.']);
        }

        $goal = HrmGoal::create([
            'scope_type' => $data['scope_type'], 'employee_id' => $employee?->id, 'department_id' => $data['scope_type'] === 'department' ? $department->id : null,
            'cycle_id' => ($data['cycle_id'] ?? '') === '' ? null : $data['cycle_id'], 'title' => trim($data['title']), 'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'unit' => trim((string) ($data['unit'] ?? '')) ?: null, 'target_value' => $data['target_value'], 'current_value' => $data['current_value'] ?? 0,
            'due_date' => ($data['due_date'] ?? '') === '' ? null : $data['due_date'], 'status' => $status, 'created_by_user_id' => $request->user('web')->id,
            'decided_by_user_id' => $status === 'active' ? $request->user('web')->id : null, 'decided_at' => $status === 'active' ? now() : null,
        ]);

        $who = $employee?->fullName() ?? $department->name;
        $this->audit->tenant('hrm.employee_changed', "{$who} için “{$goal->title}” hedefi oluşturuldu.", $goal, ['tur' => 'hedef', 'durum' => $status]);

        return redirect()->route('hrm.performans.goals.show', ['id' => $goal->id])->with('status', $status === 'pending' ? 'Hedef onaya gönderildi.' : 'Hedef oluşturuldu.');
    }

    public function show(Request $request, int $id): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $goal = $this->goals()->with(['employee', 'department', 'updates'])->findOrFail($id);
        $ownId = $this->scope->own()?->id;

        return view('hrm::performans.goal-show', [
            'goal' => $goal,
            'canProgress' => $goal->status === 'active' && $this->canWork($goal),
            'canCancel' => in_array($goal->status, ['pending', 'active'], true) && $this->canWork($goal),
            'canDecide' => $this->access->can('performans.approve') && $goal->status === 'pending' && $goal->scope_type === 'employee' && ($goal->employee_id !== $ownId || $this->access->isAdmin()),
        ]);
    }

    public function progress(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $goal = $this->goals()->findOrFail($id);

        if ($goal->status !== 'active' || ! $this->canWork($goal)) {
            throw ValidationException::withMessages(['goal' => 'Bu hedefin ilerlemesi güncellenemez.']);
        }

        $data = $request->validate(['value' => ['required', 'numeric', 'min:0', 'max:9999999999'], 'note' => ['nullable', 'string', 'max:255']], ['value.required' => 'Güncel değeri girin.']);

        $goal->update(['current_value' => $data['value'], 'status' => (float) $data['value'] >= $goal->target_value ? 'completed' : 'active']);
        HrmGoalUpdate::create(['goal_id' => $goal->id, 'value' => $data['value'], 'note' => trim((string) ($data['note'] ?? '')) ?: null, 'user_id' => $request->user('web')->id]);
        $this->audit->tenant('hrm.employee_changed', "“{$goal->title}” hedefinin ilerlemesi güncellendi (%{$goal->progress()}).", $goal, ['tur' => 'hedef']);

        return back()->with('status', $goal->status === 'completed' ? 'Hedef tamamlandı.' : 'İlerleme kaydedildi.');
    }

    public function complete(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $goal = $this->goals()->findOrFail($id);

        if ($goal->status !== 'active' || ! $this->canWork($goal)) {
            throw ValidationException::withMessages(['goal' => 'Bu hedef tamamlanamaz.']);
        }

        $goal->update(['status' => 'completed']);
        $this->audit->tenant('hrm.employee_changed', "“{$goal->title}” hedefi tamamlandı olarak işaretlendi.", $goal, ['tur' => 'hedef']);

        return back()->with('status', 'Hedef tamamlandı.');
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $goal = $this->goals()->findOrFail($id);

        if (! in_array($goal->status, ['pending', 'active'], true) || ! $this->canWork($goal)) {
            throw ValidationException::withMessages(['goal' => 'Bu hedef iptal edilemez.']);
        }

        $goal->update(['status' => 'cancelled']);
        $this->audit->tenant('hrm.employee_changed', "“{$goal->title}” hedefi iptal edildi.", $goal, ['tur' => 'hedef']);

        return back()->with('status', 'Hedef iptal edildi.');
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        return $this->decide($request, $id, 'active');
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        return $this->decide($request, $id, 'rejected');
    }

    private function decide(Request $request, int $id, string $to): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'performans.approve');
        $goal = $this->goals()->findOrFail($id);

        if ($goal->status !== 'pending' || $goal->scope_type !== 'employee') {
            throw ValidationException::withMessages(['goal' => 'Bu hedef onay beklemiyor.']);
        }
        if ($goal->employee_id === $this->scope->own()?->id && ! $this->access->isAdmin()) {
            throw ValidationException::withMessages(['goal' => 'Kendi hedefinizi yalnızca yönetici onaylayabilir.']);
        }

        $note = $request->validate(['decision_note' => $to === 'rejected' ? ['required', 'string', 'max:255'] : ['nullable', 'string', 'max:255']], ['decision_note.required' => 'Ret gerekçesi yazın.'])['decision_note'] ?? null;
        $goal->update(['status' => $to, 'decided_by_user_id' => $request->user('web')->id, 'decided_at' => now(), 'decision_note' => $note]);
        $this->audit->tenant('hrm.employee_changed', "“{$goal->title}” hedefi ".($to === 'active' ? 'onaylandı' : 'reddedildi').'.', $goal, ['tur' => 'hedef', 'durum' => $to]);

        return back()->with('status', $to === 'active' ? 'Hedef onaylandı.' : 'Hedef reddedildi.');
    }

    // ── Yardımcılar ──

    /** Kapsamdaki personelin hedefleri + görünür departman hedefleri. */
    private function goals(): Builder
    {
        $employeeIds = $this->scope->query()->select('id');
        $query = HrmGoal::query();

        if ($this->access->isAdmin() || $this->access->scope() === 'all') {
            return $query->where(fn ($q) => $q->where('scope_type', 'department')->orWhereIn('employee_id', $employeeIds));
        }

        $departmentIds = $this->scope->query()->whereNotNull('department_id')->pluck('department_id')->unique()->all();
        if ($own = $this->scope->own()?->department_id) {
            $departmentIds[] = $own;
        }

        return $query->where(fn ($q) => $q->where(fn ($d) => $d->where('scope_type', 'department')->whereIn('department_id', $departmentIds))->orWhereIn('employee_id', $employeeIds));
    }

    /** İlerleme / iptal yapabilir mi: yönetim, kapsamdaki "güncelleme" yetkisi sahibi ya da hedefin sahibi. Departman hedefi yalnızca yönetim. */
    private function canWork(HrmGoal $g): bool
    {
        if ($g->scope_type === 'department') {
            return $this->manage();
        }

        return $this->access->can('performans.update') || $g->employee_id === $this->scope->own()?->id;
    }

    private function manage(): bool
    {
        return $this->access->can('performans.update') && ($this->access->isAdmin() || $this->access->scope() === 'all');
    }

    private function gate(): void
    {
        abort_unless($this->settings->featureEnabled('performans', 'hedef'), 404);
    }
}
