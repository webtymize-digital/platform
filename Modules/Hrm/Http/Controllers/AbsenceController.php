<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmAbsence;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;

/** Devamsızlık kayıtları (özellik: devamsizlik). Kayıt kapsamdaki personel için tutulur. */
class AbsenceController
{
    use AuthorizesHrm;

    public function __construct(private EmployeeAccess $scope, private HrmAccess $access, private HrmSettings $settings, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->featureOn();
        $month = $this->month($request);
        $start = Carbon::parse($month.'-01');

        return view('hrm::izin.absences', [
            'absences' => $this->records()->with('employee')->whereBetween('date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
                ->orderByDesc('date')->orderByDesc('id')->paginate(30)->withQueryString(),
            'month' => $month,
            'employees' => $this->access->can('izin.update') ? $this->scope->query()->where('status', 'active')->whereNull('archived_at')->orderBy('first_name')->orderBy('last_name')->limit(1000)->get() : collect(),
            'canEdit' => $this->access->can('izin.update'),
            'canDelete' => $this->access->can('izin.delete'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->featureOn();
        $this->allow($request, 'izin.update');

        $data = $request->validate([
            'employee_id' => ['required', 'integer'], 'date' => ['required', 'date'],
            'kind' => ['required', 'in:izinsiz,gec,erken'], 'note' => ['nullable', 'string', 'max:500'],
        ], ['employee_id.required' => 'Personel seçin.', 'date.required' => 'Tarih gerekli.']);

        $employee = $this->scope->query()->find((int) $data['employee_id']);
        if (! $employee) {
            throw ValidationException::withMessages(['employee_id' => 'Bu personel için kayıt giremezsiniz.']);
        }

        $absence = HrmAbsence::create(['employee_id' => $employee->id, 'date' => $data['date'], 'kind' => $data['kind'], 'note' => $data['note'] ?? null, 'recorded_by_user_id' => $request->user('web')->id]);
        $this->audit->tenant('hrm.leave_changed', "{$employee->fullName()} için devamsızlık kaydı eklendi ({$absence->date->format('d.m.Y')}, ".HrmAbsence::KINDS[$absence->kind].').', $absence, ['tur' => 'devamsızlık']);

        return redirect()->route('hrm.izin.absences.index', ['ay' => $absence->date->format('Y-m')])->with('status', 'Devamsızlık kaydedildi.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->featureOn();
        $this->allow($request, 'izin.delete');

        $absence = $this->records()->with('employee')->findOrFail($id);
        $this->audit->tenant('hrm.leave_changed', "{$absence->employee->fullName()} için devamsızlık kaydı silindi ({$absence->date->format('d.m.Y')}).", $absence, ['tur' => 'devamsızlık']);
        $absence->delete();

        return back()->with('status', 'Kayıt silindi.');
    }

    private function records()
    {
        return HrmAbsence::query()->whereIn('employee_id', $this->scope->query()->select('id'));
    }

    private function featureOn(): void
    {
        abort_unless($this->settings->featureEnabled('izin', 'devamsizlik'), 404);
    }

    private function month(Request $request): string
    {
        $m = (string) $request->query('ay', now()->format('Y-m'));

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? $m : now()->format('Y-m');
    }
}
