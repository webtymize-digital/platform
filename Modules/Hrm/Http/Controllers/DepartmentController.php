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
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Support\HrmSettings;

/** Modül 2: departmanlar ve alt departmanlar. Rota: /ik/organizasyon */
class DepartmentController
{
    use AuthorizesHrm;

    public function __construct(private CurrentOrganization $current, private AuditLogger $audit, private HrmSettings $settings) {}

    public function index(): View
    {
        return view('hrm::organizasyon.departments', ['tree' => HrmDepartment::tree()->load('manager')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request, 'organizasyon.create');

        $data = $this->validated($request, null);
        $department = HrmDepartment::create($data + ['is_active' => true]);

        $this->log("“{$department->name}” departmanı oluşturuldu.", $department, null, $this->snapshot($department));

        return redirect()->route('hrm.organizasyon.index')->with('status', 'Departman eklendi.');
    }

    public function edit(Request $request, int $department): View
    {
        $this->allow($request, 'organizasyon.update');

        $model = HrmDepartment::findOrFail($department);
        $blocked = array_merge([$model->id], $model->descendantIds());

        return view('hrm::organizasyon.department-edit', [
            'department' => $model,
            'parents' => HrmDepartment::tree()->reject(fn ($d) => in_array($d->id, $blocked, true)),
            'managers' => $this->settings->moduleEnabled('personel') ? HrmEmployee::where('status', HrmEmployee::STATUS_ACTIVE)->orderBy('first_name')->get() : collect(),
        ]);
    }

    public function update(Request $request, int $department): RedirectResponse
    {
        $this->allow($request, 'organizasyon.update');

        $model = HrmDepartment::findOrFail($department);
        $before = $this->snapshot($model);

        $data = $this->validated($request, $model);
        $data['is_active'] = $request->boolean('is_active');

        // Yönetici seçimi yalnızca Personel modülü açıkken yapılır; kapalıyken mevcut değer korunur
        if ($this->settings->moduleEnabled('personel') && $request->has('manager_id')) {
            $data['manager_id'] = $request->validate([
                'manager_id' => ['nullable', 'integer', Rule::exists('hrm_employees', 'id')->where('organization_id', $this->current->id())],
            ])['manager_id'] ?? null;
        }

        $model->update($data);

        $this->log("“{$model->name}” departmanı güncellendi.", $model, $before, $this->snapshot($model));

        return redirect()->route('hrm.organizasyon.index')->with('status', 'Departman güncellendi.');
    }

    public function toggle(Request $request, int $department): RedirectResponse
    {
        $this->allow($request, 'organizasyon.update');

        $model = HrmDepartment::findOrFail($department);
        $before = $this->snapshot($model);

        $model->update(['is_active' => ! $model->is_active]);

        $this->log("“{$model->name}” departmanı ".($model->is_active ? 'aktif' : 'pasif').' yapıldı.', $model, $before, $this->snapshot($model));

        return redirect()->route('hrm.organizasyon.index')->with('status', 'Durum güncellendi.');
    }

    public function destroy(Request $request, int $department): RedirectResponse
    {
        $this->allow($request, 'organizasyon.delete');

        $model = HrmDepartment::findOrFail($department);

        if ($model->children()->exists()) {
            throw ValidationException::withMessages(['department' => 'Alt departmanı olan departman silinemez. Önce alt departmanları taşıyın ya da silin; ya da departmanı pasif yapın.']);
        }

        if (HrmEmployee::where('department_id', $model->id)->exists()) {
            throw ValidationException::withMessages(['department' => 'Bu departmanda personel kayıtlı olduğu için silinemez. Silmek yerine pasif yapabilirsiniz.']);
        }

        $before = $this->snapshot($model);
        $name = $model->name;
        $model->delete();

        $this->log("“{$name}” departmanı silindi.", null, $before, null);

        return redirect()->route('hrm.organizasyon.index')->with('status', 'Departman silindi.');
    }

    private function validated(Request $request, ?HrmDepartment $department): array
    {
        $orgId = $this->current->id();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'parent_id' => ['nullable', 'integer', Rule::exists('hrm_departments', 'id')->where('organization_id', $orgId)],
        ]);

        $parentId = $data['parent_id'] ?? null;

        // Bir departman kendisinin ya da kendi altındakilerin altına taşınamaz (döngü olur)
        if ($department && $parentId !== null && ($parentId === $department->id || in_array($parentId, $department->descendantIds(), true))) {
            throw ValidationException::withMessages(['parent_id' => 'Bir departman kendisinin ya da alt departmanlarının altına taşınamaz.']);
        }

        // Aynı üst departmanın altında aynı ad iki kez olmasın
        $duplicate = HrmDepartment::where('parent_id', $parentId)
            ->where('name', $data['name'])
            ->when($department, fn ($q) => $q->where('id', '!=', $department->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['name' => 'Bu üst departmanın altında aynı adlı bir departman zaten var.']);
        }

        return ['name' => trim($data['name']), 'description' => $data['description'] ?? null, 'parent_id' => $parentId];
    }

    private function snapshot(HrmDepartment $d): array
    {
        return ['ad' => $d->name, 'ust_departman' => $d->parent?->name, 'yonetici' => $d->manager?->fullName(), 'aktif' => (bool) $d->is_active, 'aciklama' => $d->description];
    }

    private function log(string $description, ?HrmDepartment $subject, ?array $before, ?array $after): void
    {
        $this->audit->tenant('hrm.org_changed', $description, $subject, ['tur' => 'departman', 'onceki' => $before, 'yeni' => $after]);
    }
}
