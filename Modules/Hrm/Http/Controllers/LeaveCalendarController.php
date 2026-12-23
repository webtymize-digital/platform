<?php

namespace Modules\Hrm\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmHoliday;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmSettings;

/** İzin takvimi (özellik: takvim): seçilen ayda kapsamdaki personelden kimin ne zaman izinde olduğu. */
class LeaveCalendarController
{
    public function __construct(private EmployeeAccess $scope, private HrmSettings $settings) {}

    public function index(Request $request): View
    {
        abort_unless($this->settings->featureEnabled('izin', 'takvim'), 404);

        $month = (string) $request->query('ay', now()->format('Y-m'));
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : now()->format('Y-m');
        $first = Carbon::parse($month.'-01')->startOfDay();
        $last = $first->copy()->endOfMonth()->startOfDay();
        $department = (int) $request->query('departman', 0);

        $requests = HrmLeaveRequest::with(['employee', 'type'])
            ->whereIn('employee_id', $this->scope->query()->select('id'))
            ->whereIn('status', [HrmLeaveRequest::PENDING, HrmLeaveRequest::APPROVED])
            ->where('start_date', '<=', $last->toDateString())->where('end_date', '>=', $first->toDateString())
            ->when($department > 0, fn ($q) => $q->whereIn('employee_id', HrmEmployee::where('department_id', $department)->select('id')))
            ->get();

        $rows = [];
        foreach ($requests as $r) {
            $row = &$rows[$r->employee_id];
            $row['employee'] = $r->employee;
            for ($d = $r->start_date->copy()->max($first); $d->lte($r->end_date->copy()->min($last)); $d->addDay()) {
                $key = $d->toDateString();
                // Aynı gün hem onaylı hem bekleyen varsa onaylı gösterilir
                if (($row['cells'][$key] ?? null) !== HrmLeaveRequest::APPROVED) {
                    $row['cells'][$key] = $r->status;
                }
                $row['titles'][$key] = $r->type->name;
            }
            unset($row);
        }

        uasort($rows, fn ($a, $b) => strcmp($a['employee']->fullName(), $b['employee']->fullName()));

        $days = [];
        for ($d = $first->copy(); $d->lte($last); $d->addDay()) {
            $days[] = $d->copy();
        }

        return view('hrm::izin.calendar', [
            'month' => $month, 'first' => $first, 'days' => $days, 'rows' => $rows,
            'holidays' => HrmHoliday::whereBetween('date', [$first->toDateString(), $last->toDateString()])->get()->mapWithKeys(fn ($h) => [$h->date->toDateString() => $h->name])->all(),
            'prev' => $first->copy()->subMonth()->format('Y-m'), 'next' => $first->copy()->addMonth()->format('Y-m'),
            'departments' => $this->settings->moduleEnabled('organizasyon') ? HrmDepartment::tree() : collect(),
            'department' => $department,
        ]);
    }
}
