<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmDepartmentBudget;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmPosition;
use Modules\Hrm\Models\HrmSalaryBand;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Support\SalaryLookup;

/**
 * Ücret planlama: pozisyon ücret aralıkları, departman bütçeleri ve mevcut ücretle karşılaştırma.
 * Tüm firmanın ücret dağılımını gösterdiği için yalnızca kapsamı "tümü" olanlara açıktır.
 */
class SalaryPlanningController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->guard($request, 'ucret.view');
        $year = (int) $request->query('yil', now()->year);
        $year = max(2000, min(2100, $year));

        $employees = HrmEmployee::where('status', HrmEmployee::STATUS_ACTIVE)->whereNull('archived_at')->get();
        $current = SalaryLookup::current($employees->pluck('id')->all());

        $bands = HrmSalaryBand::get()->keyBy('position_id');
        $positions = HrmPosition::orderBy('name')->get();
        $positionRows = $positions->map(function ($p) use ($employees, $current, $bands) {
            $band = $bands->get($p->id);
            $min = $band ? (float) $band->min_gross : null;
            $max = $band ? (float) $band->max_gross : null;
            $people = $employees->where('position_id', $p->id);
            $out = 0;
            foreach ($people as $e) {
                $s = $current->get($e->id);
                if ($s && $band && $s->period === 'aylik' && ($s->grossValue() < $min || $s->grossValue() > $max)) {
                    $out++;
                }
            }

            return ['position' => $p, 'min' => $min, 'max' => $max, 'count' => $people->count(), 'outside' => $out];
        });

        $budgets = HrmDepartmentBudget::where('year', $year)->get()->keyBy('department_id');
        $departmentRows = HrmDepartment::orderBy('name')->get()->map(function ($d) use ($employees, $current, $budgets) {
            $people = $employees->where('department_id', $d->id);
            $total = $people->sum(fn ($e) => ($s = $current->get($e->id)) && $s->period === 'aylik' ? $s->grossValue() : 0);
            $budget = $budgets->get($d->id);

            return ['department' => $d, 'budget' => $budget ? (float) $budget->monthly_gross : null, 'total' => $total, 'count' => $people->count()];
        });

        return view('hrm::ucret.planning', [
            'year' => $year, 'positionRows' => $positionRows, 'departmentRows' => $departmentRows,
            'canEdit' => $this->access->can('ucret.update'),
        ]);
    }

    public function saveBand(Request $request, int $position): RedirectResponse
    {
        $this->guard($request, 'ucret.update');
        $p = HrmPosition::findOrFail($position);

        $data = $request->validate(['min_gross' => ['nullable', 'numeric', 'min:0', 'max:99999999'], 'max_gross' => ['nullable', 'numeric', 'min:0', 'max:99999999']], ['min_gross.numeric' => 'En az tutar sayı olmalı.', 'max_gross.numeric' => 'En çok tutar sayı olmalı.']);

        if (($data['min_gross'] ?? '') === '' && ($data['max_gross'] ?? '') === '') {
            HrmSalaryBand::where('position_id', $p->id)->delete();
            $this->audit->tenant('hrm.salary_changed', "“{$p->name}” pozisyonunun ücret aralığı kaldırıldı.", null, ['tur' => 'ücret aralığı']);

            return back()->with('status', 'Ücret aralığı kaldırıldı.');
        }

        if (($data['min_gross'] ?? '') === '' || ($data['max_gross'] ?? '') === '') {
            throw ValidationException::withMessages(['min_gross' => 'En az ve en çok tutarı birlikte girin.']);
        }
        if ((float) $data['min_gross'] > (float) $data['max_gross']) {
            throw ValidationException::withMessages(['min_gross' => 'En az tutar en çok tutardan büyük olamaz.']);
        }

        HrmSalaryBand::updateOrCreate(['position_id' => $p->id], ['min_gross' => SalaryLookup::normalize($data['min_gross']), 'max_gross' => SalaryLookup::normalize($data['max_gross'])]);
        $this->audit->tenant('hrm.salary_changed', "“{$p->name}” pozisyonunun ücret aralığı güncellendi.", null, ['tur' => 'ücret aralığı', 'min' => (float) $data['min_gross'], 'max' => (float) $data['max_gross']]);

        return back()->with('status', 'Ücret aralığı kaydedildi.');
    }

    public function saveBudget(Request $request, int $department): RedirectResponse
    {
        $this->guard($request, 'ucret.update');
        $d = HrmDepartment::findOrFail($department);

        $data = $request->validate(['year' => ['required', 'integer', 'min:2000', 'max:2100'], 'monthly_gross' => ['nullable', 'numeric', 'min:0', 'max:999999999']], ['monthly_gross.numeric' => 'Bütçe sayı olmalı.']);

        if (($data['monthly_gross'] ?? '') === '') {
            HrmDepartmentBudget::where('department_id', $d->id)->where('year', $data['year'])->delete();
            $this->audit->tenant('hrm.salary_changed', "“{$d->name}” departmanının {$data['year']} bütçesi kaldırıldı.", null, ['tur' => 'bütçe']);

            return back()->with('status', 'Bütçe kaldırıldı.');
        }

        HrmDepartmentBudget::updateOrCreate(['department_id' => $d->id, 'year' => $data['year']], ['monthly_gross' => SalaryLookup::normalize($data['monthly_gross'])]);
        $this->audit->tenant('hrm.salary_changed', "“{$d->name}” departmanının {$data['year']} bütçesi güncellendi.", null, ['tur' => 'bütçe', 'aylik_brut' => (float) $data['monthly_gross']]);

        return back()->with('status', 'Bütçe kaydedildi.');
    }

    private function guard(Request $request, string $permission): void
    {
        abort_unless($this->settings->featureEnabled('ucret', 'planlama'), 404);
        $this->allow($request, 'alan.ucret');
        $this->allow($request, $permission);
        abort_unless($this->access->scope() === 'all' || $this->access->isAdmin(), 403);
    }
}
