<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmBenefitType;
use Modules\Hrm\Models\HrmEmployeeBenefit;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Support\SalaryLookup;

/** Yan haklar: personel başına yan hak kayıtları ve yan hak türleri. Ücret gibi hassastır (alan.ucret şart). */
class BenefitController
{
    use AuthorizesHrm;

    public function __construct(
        private CurrentOrganization $current,
        private HrmAccess $access,
        private EmployeeAccess $scope,
        private HrmSettings $settings,
        private AuditLogger $audit,
    ) {}

    public function store(Request $request, int $employee): RedirectResponse
    {
        $this->guard($request, 'ucret.create');
        $e = $this->scope->find($employee);

        $data = $request->validate([
            'benefit_type_id' => ['required', 'integer'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'period' => ['required', 'in:aylik,yillik,tek_sefer'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['starts_on.required' => 'Başlangıç tarihi gerekli.', 'ends_on.after_or_equal' => 'Bitiş tarihi başlangıçtan önce olamaz.', 'amount.numeric' => 'Tutar sayı olmalı.']);

        $type = HrmBenefitType::where('is_active', true)->find((int) $data['benefit_type_id']);
        if (! $type) {
            throw ValidationException::withMessages(['benefit_type_id' => 'Geçerli bir yan hak türü seçin.']);
        }

        $benefit = HrmEmployeeBenefit::create([
            'employee_id' => $e->id, 'benefit_type_id' => $type->id,
            'amount' => ($data['amount'] ?? '') === '' ? null : SalaryLookup::normalize($data['amount']),
            'period' => $data['period'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'] ?? null, 'note' => $data['note'] ?? null,
        ]);

        $this->audit->tenant('hrm.salary_changed', "{$e->fullName()} için “{$type->name}” yan hakkı eklendi.", $benefit, [
            'tur' => 'yan hak', 'tutar' => $benefit->amount === null ? null : (float) $benefit->amount, 'baslangic' => $data['starts_on'], 'bitis' => $data['ends_on'] ?? null,
        ]);

        return redirect()->route('hrm.ucret.show', ['employee' => $e->id])->with('status', 'Yan hak eklendi.');
    }

    /** Yan hakkı sonlandırır (bitiş tarihi koyar); kayıt geçmişte kalır. */
    public function end(Request $request, int $id): RedirectResponse
    {
        $this->guard($request, 'ucret.update');
        $benefit = HrmEmployeeBenefit::with(['type', 'employee'])->whereIn('employee_id', $this->scope->query()->select('id'))->findOrFail($id);

        $data = $request->validate(['ends_on' => ['required', 'date', 'after_or_equal:'.$benefit->starts_on->toDateString()]], ['ends_on.required' => 'Bitiş tarihi gerekli.', 'ends_on.after_or_equal' => 'Bitiş tarihi başlangıçtan önce olamaz.']);

        $benefit->update(['ends_on' => $data['ends_on']]);
        $this->audit->tenant('hrm.salary_changed', "{$benefit->employee->fullName()} için “{$benefit->type->name}” yan hakkı sonlandırıldı.", $benefit, ['tur' => 'yan hak', 'bitis' => $data['ends_on']]);

        return redirect()->route('hrm.ucret.show', ['employee' => $benefit->employee_id])->with('status', 'Yan hak sonlandırıldı.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->guard($request, 'ucret.delete');
        $benefit = HrmEmployeeBenefit::with(['type', 'employee'])->whereIn('employee_id', $this->scope->query()->select('id'))->findOrFail($id);
        $employeeId = $benefit->employee_id;

        $this->audit->tenant('hrm.salary_changed', "{$benefit->employee->fullName()} için “{$benefit->type->name}” yan hak kaydı silindi.", null, [
            'tur' => 'yan hak', 'tutar' => $benefit->amount === null ? null : (float) $benefit->amount, 'baslangic' => $benefit->starts_on->toDateString(),
        ]);
        $benefit->delete();

        return redirect()->route('hrm.ucret.show', ['employee' => $employeeId])->with('status', 'Yan hak kaydı silindi.');
    }

    // ── Yan hak türleri ──

    public function types(Request $request)
    {
        $this->guard($request, 'ucret.update');

        return view('hrm::ucret.benefit-types', ['types' => HrmBenefitType::orderByDesc('is_active')->orderBy('name')->get(), 'canDelete' => $this->access->can('ucret.delete')]);
    }

    public function typeStore(Request $request): RedirectResponse
    {
        $this->guard($request, 'ucret.update');
        $name = $this->typeName($request, null);
        HrmBenefitType::create(['name' => $name, 'is_active' => true]);
        $this->audit->tenant('hrm.salary_changed', "“{$name}” yan hak türü eklendi.", null, ['tur' => 'yan hak türü']);

        return redirect()->route('hrm.ucret.types.index')->with('status', 'Yan hak türü eklendi.');
    }

    public function typeToggle(Request $request, int $id): RedirectResponse
    {
        $this->guard($request, 'ucret.update');
        $type = HrmBenefitType::findOrFail($id);
        $type->update(['is_active' => ! $type->is_active]);
        $this->audit->tenant('hrm.salary_changed', "“{$type->name}” yan hak türü ".($type->is_active ? 'aktif' : 'pasif').' yapıldı.', null, ['tur' => 'yan hak türü']);

        return redirect()->route('hrm.ucret.types.index')->with('status', 'Durum güncellendi.');
    }

    public function typeDestroy(Request $request, int $id): RedirectResponse
    {
        $this->guard($request, 'ucret.delete');
        $type = HrmBenefitType::findOrFail($id);

        if (HrmEmployeeBenefit::where('benefit_type_id', $type->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'Bu türde yan hak kaydı olduğu için silinemez. Pasif yapabilirsiniz.']);
        }

        $type->delete();
        $this->audit->tenant('hrm.salary_changed', "“{$type->name}” yan hak türü silindi.", null, ['tur' => 'yan hak türü']);

        return redirect()->route('hrm.ucret.types.index')->with('status', 'Yan hak türü silindi.');
    }

    private function guard(Request $request, string $permission): void
    {
        abort_unless($this->settings->featureEnabled('ucret', 'yan_haklar'), 404);
        $this->allow($request, 'alan.ucret');
        $this->allow($request, $permission);
    }

    private function typeName(Request $request, ?int $ignore): string
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('hrm_benefit_types', 'name')->where('organization_id', $this->current->id())->ignore($ignore)],
        ], ['name.required' => 'Ad gerekli.', 'name.unique' => 'Bu adla bir yan hak türü zaten var.']);

        return trim($data['name']);
    }
}
