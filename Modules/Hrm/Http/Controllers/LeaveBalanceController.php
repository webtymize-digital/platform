<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmLeaveBalance;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\LeaveCalculator;

/** İzin bakiyeleri: kapsamdaki personelin hak / kullanılan / bekleyen / kalan günleri; hak elle ayarlanabilir. */
class LeaveBalanceController
{
    use AuthorizesHrm;

    public function __construct(private EmployeeAccess $scope, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $year = $this->year($request);
        $term = trim((string) $request->query('q', ''));

        $query = $this->employees();
        if ($term !== '') {
            $like = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $query->where(fn ($q) => $q->where('first_name', $like, $pattern)->orWhere('last_name', $like, $pattern)->orWhere('employee_number', $like, $pattern)
                ->orWhereRaw("(first_name || ' ' || last_name) {$like} ?", [$pattern]));
        }

        $employees = $query->paginate(25)->withQueryString();
        $types = $this->limitedTypes();

        return view('hrm::izin.balances', [
            'employees' => $employees,
            'types' => $types,
            'summary' => $employees->isEmpty() || $types->isEmpty() ? [] : LeaveCalculator::summary(collect($employees->items()), $types, $year),
            'year' => $year,
            'q' => $term,
            'canEdit' => app(\Modules\Hrm\Support\HrmAccess::class)->can('izin.update'),
        ]);
    }

    public function edit(Request $request, int $employeeId): View
    {
        $this->allow($request, 'izin.update');
        $employee = $this->scope->find($employeeId);
        $year = $this->year($request);
        $types = $this->limitedTypes();

        return view('hrm::izin.balance-edit', [
            'employee' => $employee, 'types' => $types, 'year' => $year,
            'summary' => $types->isEmpty() ? [] : LeaveCalculator::summary(collect([$employee]), $types, $year)[$employee->id],
        ]);
    }

    public function update(Request $request, int $employeeId): RedirectResponse
    {
        $this->allow($request, 'izin.update');
        $employee = $this->scope->find($employeeId);
        $year = $this->year($request);
        $types = $this->limitedTypes()->keyBy('id');

        $input = $request->validate(['entitled' => ['nullable', 'array'], 'entitled.*' => ['nullable', 'numeric', 'min:0', 'max:365']], ['entitled.*.numeric' => 'Hak gün olarak sayı olmalı.', 'entitled.*.max' => 'Hak en fazla 365 gün olabilir.'])['entitled'] ?? [];

        $changes = [];
        foreach ($input as $typeId => $value) {
            $type = $types->get((int) $typeId);
            if (! $type) {
                throw ValidationException::withMessages(['entitled' => 'Geçersiz izin türü.']);
            }

            $existing = HrmLeaveBalance::where(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year])->first();

            if ($value === null || $value === '') {
                if ($existing) {
                    $existing->delete();
                    $changes[] = "{$type->name}: elle ayar kaldırıldı";
                }
                continue;
            }

            $value = round((float) $value, 1);
            if ($existing && (float) $existing->entitled === $value) {
                continue;
            }

            HrmLeaveBalance::updateOrCreate(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year], ['entitled' => $value]);
            $changes[] = "{$type->name}: ".LeaveCalculator::fmt($value).' gün';
        }

        if ($changes) {
            $this->audit->tenant('hrm.leave_changed', "{$employee->fullName()} için {$year} yılı izin hakkı ayarlandı: ".implode('; ', $changes).'.', $employee, ['tur' => 'bakiye', 'yil' => $year]);
        }

        return redirect()->route('hrm.izin.balances.index', ['yil' => $year])->with('status', 'İzin hakları kaydedildi.');
    }

    private function employees(): Builder
    {
        return $this->scope->query()->where('status', 'active')->whereNull('archived_at')->orderBy('first_name')->orderBy('last_name');
    }

    private function limitedTypes()
    {
        return HrmLeaveType::where('is_active', true)->whereIn('accrual', ['fixed', 'seniority'])->orderBy('name')->get()->filter(fn (HrmLeaveType $t) => $t->isLimited())->values();
    }

    private function year(Request $request): int
    {
        $year = (int) $request->query('yil', now()->year);

        return ($year >= 2000 && $year <= 2100) ? $year : (int) now()->year;
    }
}
