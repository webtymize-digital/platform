<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmLeaveBalance;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Support\LeaveCalculator;

/** İzin türleri. Yönetmek için izin düzenleme yetkisi gerekir; kullanılan tür silinmez, pasif yapılır. */
class LeaveTypeController
{
    use AuthorizesHrm;

    public function __construct(private CurrentOrganization $current, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->allow($request, 'izin.update');

        return view('hrm::izin.types', ['types' => HrmLeaveType::orderByDesc('is_active')->orderBy('name')->get(), 'tiers' => LeaveCalculator::DEFAULT_TIERS]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request, 'izin.update');

        $type = HrmLeaveType::create($this->validated($request, null) + ['is_active' => true]);
        $this->log("“{$type->name}” izin türü eklendi.", $type, null, $this->snapshot($type));

        return redirect()->route('hrm.izin.types.index')->with('status', 'İzin türü eklendi.');
    }

    public function edit(Request $request, int $id): View
    {
        $this->allow($request, 'izin.update');
        $type = HrmLeaveType::findOrFail($id);

        return view('hrm::izin.type-edit', ['type' => $type, 'tiers' => $type->seniority_tiers ?: LeaveCalculator::DEFAULT_TIERS]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'izin.update');
        $type = HrmLeaveType::findOrFail($id);
        $before = $this->snapshot($type);

        $type->update($this->validated($request, $type));
        $this->log("“{$type->name}” izin türü güncellendi.", $type, $before, $this->snapshot($type));

        return redirect()->route('hrm.izin.types.index')->with('status', 'İzin türü güncellendi.');
    }

    public function toggle(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'izin.update');
        $type = HrmLeaveType::findOrFail($id);
        $before = $this->snapshot($type);
        $type->update(['is_active' => ! $type->is_active]);
        $this->log("“{$type->name}” izin türü ".($type->is_active ? 'aktif' : 'pasif').' yapıldı.', $type, $before, $this->snapshot($type));

        return redirect()->route('hrm.izin.types.index')->with('status', 'Durum güncellendi.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'izin.delete');
        $type = HrmLeaveType::findOrFail($id);

        if (HrmLeaveRequest::where('leave_type_id', $type->id)->exists() || HrmLeaveBalance::where('leave_type_id', $type->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'Bu izin türü talep ya da bakiye kayıtlarında kullanıldığı için silinemez. Silmek yerine pasif yapabilirsiniz.']);
        }

        $before = $this->snapshot($type);
        $name = $type->name;
        $type->delete();
        $this->log("“{$name}” izin türü silindi.", null, $before, null);

        return redirect()->route('hrm.izin.types.index')->with('status', 'İzin türü silindi.');
    }

    private function validated(Request $request, ?HrmLeaveType $type): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('hrm_leave_types', 'name')->where('organization_id', $this->current->id())->ignore($type?->id)],
            'accrual' => ['required', 'in:unlimited,fixed,seniority'],
            'annual_days' => ['nullable', 'numeric', 'min:0', 'max:365'],
            'tier_years' => ['nullable', 'array', 'max:6'],
            'tier_years.*' => ['nullable', 'integer', 'min:0', 'max:60'],
            'tier_days' => ['nullable', 'array', 'max:6'],
            'tier_days.*' => ['nullable', 'numeric', 'min:0', 'max:365'],
        ], ['name.unique' => 'Bu adla bir izin türü zaten var.', 'name.required' => 'İzin türü adı gerekli.']);

        $tiers = null;
        $annual = null;

        if ($data['accrual'] === 'fixed') {
            if (($data['annual_days'] ?? '') === '') {
                throw ValidationException::withMessages(['annual_days' => 'Yıllık hak (gün) girin.']);
            }
            $annual = round((float) $data['annual_days'], 1);
        }

        if ($data['accrual'] === 'seniority') {
            $tiers = [];
            foreach (($data['tier_years'] ?? []) as $i => $years) {
                $days = $data['tier_days'][$i] ?? null;
                if ($years === null || $years === '' || $days === null || $days === '') {
                    continue;
                }
                $tiers[] = ['years' => (int) $years, 'days' => round((float) $days, 1)];
            }
            if (! $tiers) {
                throw ValidationException::withMessages(['tier_years' => 'En az bir kıdem basamağı girin (örn. 1 yıl → 14 gün).']);
            }
            usort($tiers, fn ($a, $b) => $a['years'] <=> $b['years']);
        }

        return ['name' => trim($data['name']), 'is_paid' => $request->boolean('is_paid'), 'accrual' => $data['accrual'], 'annual_days' => $annual, 'seniority_tiers' => $tiers];
    }

    private function snapshot(HrmLeaveType $t): array
    {
        return ['ad' => $t->name, 'ucretli' => (bool) $t->is_paid, 'hak' => $t->accrual, 'gun' => $t->annual_days, 'aktif' => (bool) $t->is_active];
    }

    private function log(string $description, ?HrmLeaveType $subject, ?array $before, ?array $after): void
    {
        $this->audit->tenant('hrm.leave_changed', $description, $subject, ['tur' => 'izin türü', 'onceki' => $before, 'yeni' => $after]);
    }
}
