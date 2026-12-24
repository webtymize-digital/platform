<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmScheduleAssignment;
use Modules\Hrm\Models\HrmWorkSchedule;
use Modules\Hrm\Support\HrmAccess;

/**
 * Çalışma düzenleri ve atamaları: işletme (varsayılan), departman ya da personel bazında. Yönetmek için devam.update gerekir.
 * Atamalar tarihle geçerlidir; yeni atama eskiyi silmez, eski atamalar geçmiş olarak kalır. Kullanılan düzen silinmez, pasif yapılır.
 */
class ScheduleController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->manage($request);

        return view('hrm::devam.schedules', [
            'schedules' => HrmWorkSchedule::orderByDesc('is_active')->orderByDesc('is_default')->orderBy('name')->get(),
            'assignments' => HrmScheduleAssignment::with('schedule')->orderByDesc('valid_from')->orderByDesc('id')->limit(200)->get(),
            'departments' => HrmDepartment::where('is_active', true)->orderBy('name')->get(),
            'employees' => HrmEmployee::where('status', 'active')->orderBy('first_name')->orderBy('last_name')->limit(1500)->get(),
            'targetNames' => [
                'department' => HrmDepartment::pluck('name', 'id')->all(),
                'employee' => HrmEmployee::get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($e) => [$e->id => $e->fullName()])->all(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->manage($request);
        $data = $this->validated($request, null);

        $schedule = HrmWorkSchedule::create($data + ['is_active' => true, 'is_default' => false]);
        $this->audit->tenant('hrm.leave_changed', "“{$schedule->name}” çalışma düzeni eklendi.", $schedule, ['tur' => 'calisma_duzeni']);

        return back()->with('status', 'Çalışma düzeni eklendi.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->manage($request);
        $schedule = HrmWorkSchedule::findOrFail($id);
        $schedule->update($this->validated($request, $schedule));
        $this->audit->tenant('hrm.leave_changed', "“{$schedule->name}” çalışma düzeni güncellendi.", $schedule, ['tur' => 'calisma_duzeni']);

        return back()->with('status', 'Çalışma düzeni güncellendi.');
    }

    public function makeDefault(Request $request, int $id): RedirectResponse
    {
        $this->manage($request);
        $schedule = HrmWorkSchedule::where('is_active', true)->findOrFail($id);

        HrmWorkSchedule::where('is_default', true)->update(['is_default' => false]);
        $schedule->update(['is_default' => true]);
        $this->audit->tenant('hrm.leave_changed', "“{$schedule->name}” varsayılan çalışma düzeni yapıldı.", $schedule, ['tur' => 'calisma_duzeni']);

        return back()->with('status', 'Varsayılan düzen değişti.');
    }

    public function toggle(Request $request, int $id): RedirectResponse
    {
        $this->manage($request);
        $schedule = HrmWorkSchedule::findOrFail($id);

        if ($schedule->is_active && $schedule->is_default) {
            throw ValidationException::withMessages(['schedule' => 'Varsayılan düzen pasif yapılamaz. Önce başka bir düzeni varsayılan yapın.']);
        }

        $schedule->update(['is_active' => ! $schedule->is_active]);

        return back()->with('status', $schedule->is_active ? 'Düzen aktif edildi.' : 'Düzen pasif yapıldı.');
    }

    public function assign(Request $request): RedirectResponse
    {
        $this->manage($request);

        $data = $request->validate([
            'target_type' => ['required', 'in:department,employee'], 'target_id' => ['required', 'integer'],
            'schedule_id' => ['required', 'integer'], 'valid_from' => ['required', 'date'],
        ], ['target_id.required' => 'Departman ya da personel seçin.', 'schedule_id.required' => 'Çalışma düzeni seçin.', 'valid_from.required' => 'Geçerlilik başlangıcı gerekli.']);

        $schedule = HrmWorkSchedule::where('is_active', true)->find((int) $data['schedule_id']);
        $target = $data['target_type'] === 'department' ? HrmDepartment::find((int) $data['target_id']) : HrmEmployee::find((int) $data['target_id']);

        if (! $schedule) {
            throw ValidationException::withMessages(['schedule_id' => 'Geçerli bir çalışma düzeni seçin.']);
        }
        if (! $target) {
            throw ValidationException::withMessages(['target_id' => 'Geçerli bir departman ya da personel seçin.']);
        }

        $a = HrmScheduleAssignment::create(['target_type' => $data['target_type'], 'target_id' => $target->id, 'schedule_id' => $schedule->id, 'valid_from' => $data['valid_from']]);
        $this->audit->tenant('hrm.leave_changed', "“{$schedule->name}” düzeni atandı ({$data['valid_from']}).", $a, ['tur' => 'calisma_duzeni_atama', 'hedef' => $data['target_type']]);

        return back()->with('status', 'Düzen atandı.');
    }

    public function unassign(Request $request, int $id): RedirectResponse
    {
        $this->manage($request);
        HrmScheduleAssignment::findOrFail($id)->delete();

        return back()->with('status', 'Atama kaldırıldı. Atamadan önceki düzen geçerli olur.');
    }

    /** Çalışma düzeni tüm firmayı etkiler: düzenleme yetkisi ve "tüm personel" kapsamı gerekir (departman kapsamlı roller yönetemez). */
    private function manage(Request $request): void
    {
        $this->allow($request, 'devam.update');

        if (! $this->access->isAdmin() && $this->access->scope() !== 'all') {
            abort(403);
        }
    }

    private function validated(Request $request, ?HrmWorkSchedule $schedule): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'work_days' => ['required', 'array', 'min:1'], 'work_days.*' => ['integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'], 'end_time' => ['required', 'date_format:H:i'],
            'break_minutes' => ['nullable', 'integer', 'between:0,480'], 'break_paid' => ['nullable', 'boolean'],
            'grace_minutes' => ['nullable', 'integer', 'between:0,120'],
        ], ['name.required' => 'Düzen adı gerekli.', 'work_days.required' => 'En az bir çalışma günü seçin.', 'start_time.required' => 'Başlangıç saati gerekli.', 'end_time.required' => 'Bitiş saati gerekli.', 'start_time.date_format' => 'Saat SS:DD biçiminde olmalı.', 'end_time.date_format' => 'Saat SS:DD biçiminde olmalı.']);

        if (HrmWorkSchedule::where('name', $data['name'])->when($schedule, fn ($q) => $q->where('id', '!=', $schedule->id))->exists()) {
            throw ValidationException::withMessages(['name' => 'Bu adda bir çalışma düzeni zaten var.']);
        }

        $days = array_values(array_unique(array_map('intval', $data['work_days'])));
        sort($days);

        $probe = new HrmWorkSchedule(['start_time' => $data['start_time'], 'end_time' => $data['end_time'], 'break_minutes' => (int) ($data['break_minutes'] ?? 0), 'break_paid' => $request->boolean('break_paid')]);
        if ($probe->expectedMinutes() <= 0) {
            throw ValidationException::withMessages(['end_time' => 'Mesai süresi molayı karşılamıyor. Saatleri ya da molayı kontrol edin.']);
        }

        return [
            'name' => $data['name'], 'work_days' => $days, 'start_time' => $data['start_time'], 'end_time' => $data['end_time'],
            'break_minutes' => (int) ($data['break_minutes'] ?? 0), 'break_paid' => $request->boolean('break_paid'), 'grace_minutes' => (int) ($data['grace_minutes'] ?? 0),
        ];
    }
}
