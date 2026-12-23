<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Memberships\Models\Membership;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Models\HrmRole;
use Modules\Hrm\Models\HrmRoleAssignment;
use Modules\Hrm\Support\Catalog;
use Modules\Hrm\Support\HrmAccess;

/**
 * Rol yönetimi: rol oluşturma/düzenleme/silme ve kullanıcılara (birden fazla) rol atama.
 * Kimse sahip olmadığı yetkiyi bir role ekleyemez ya da ona rol olarak veremez (yetki yükseltme engeli);
 * işletme yöneticisi rolünü yalnızca işletme yöneticileri atayabilir. Kimse kendi rollerini değiştiremez.
 */
class RoleController
{
    public function __construct(
        private CurrentOrganization $current,
        private HrmAccess $access,
        private AuditLogger $audit,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeManage($request);

        $roles = HrmRole::withCount('assignments')->orderByRaw('system_key is null')->orderBy('id')->get();

        $members = Membership::with('user:id,name,email')
            ->where('status', Membership::STATUS_ACTIVE)
            ->whereIn('id', ProductAccess::where('product_key', 'hrm')->select('membership_id'))
            ->orderBy('id')
            ->get();

        $assigned = HrmRoleAssignment::get(['membership_id', 'hrm_role_id'])->groupBy('membership_id')
            ->map(fn ($rows) => $rows->pluck('hrm_role_id')->all());

        return view('hrm::roles.index', [
            'roles' => $roles,
            'members' => $members,
            'assigned' => $assigned,
            'me' => $this->current->membership(),
            'isAdmin' => $this->access->isAdmin(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorizeManage($request);

        return view('hrm::roles.form', ['role' => new HrmRole(['scope' => 'all', 'permissions' => []])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $data = $this->validated($request, null);

        $role = HrmRole::create($data);

        $this->audit->tenant('hrm.role_created', "“{$role->name}” rolü oluşturuldu.", $role, ['yetkiler' => $role->permissions, 'kapsam' => $role->scope]);

        return redirect()->route('hrm.roles.index')->with('status', 'Rol oluşturuldu.');
    }

    public function edit(Request $request, int $role): View
    {
        $this->authorizeManage($request);

        $model = HrmRole::findOrFail($role);
        abort_if($model->isLocked(), 403, 'İşletme yöneticisi rolü değiştirilemez.');

        return view('hrm::roles.form', ['role' => $model]);
    }

    public function update(Request $request, int $role): RedirectResponse
    {
        $this->authorizeManage($request);

        $model = HrmRole::findOrFail($role);
        abort_if($model->isLocked(), 403, 'İşletme yöneticisi rolü değiştirilemez.');

        $before = ['yetkiler' => $model->permissions, 'kapsam' => $model->scope, 'ad' => $model->name];
        $data = $this->validated($request, $model);

        if ($model->isSystem()) {
            unset($data['name']);   // hazır rollerin adı sabit
        }

        $model->update($data);

        $this->audit->tenant('hrm.role_updated', "“{$model->name}” rolü güncellendi.", $model, [
            'onceki' => $before,
            'yeni' => ['yetkiler' => $model->permissions, 'kapsam' => $model->scope, 'ad' => $model->name],
        ]);

        return redirect()->route('hrm.roles.index')->with('status', 'Rol güncellendi.');
    }

    public function destroy(Request $request, int $role): RedirectResponse
    {
        $this->authorizeManage($request);

        $model = HrmRole::findOrFail($role);
        abort_if($model->isSystem(), 403, 'Hazır roller silinemez.');

        $this->assertCanGrant($model->permissions ?? [], 'roles');

        $name = $model->name;
        $model->delete();

        $this->audit->tenant('hrm.role_deleted', "“{$name}” rolü silindi.", null, ['ad' => $name]);

        return redirect()->route('hrm.roles.index')->with('status', 'Rol silindi.');
    }

    public function assign(Request $request, int $membership): RedirectResponse
    {
        $this->authorizeManage($request);

        $target = Membership::where('status', Membership::STATUS_ACTIVE)
            ->whereIn('id', ProductAccess::where('product_key', 'hrm')->select('membership_id'))
            ->findOrFail($membership);

        abort_if($target->id === $this->current->membership()?->id && ! $this->access->isAdmin(), 403, 'Kendi rollerinizi değiştiremezsiniz.');

        $data = $request->validate([
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', Rule::exists('hrm_roles', 'id')->where('organization_id', $this->current->id())],
        ]);

        $wanted = HrmRole::whereIn('id', $data['roles'] ?? [])->get();
        $current = HrmRoleAssignment::where('membership_id', $target->id)->pluck('hrm_role_id')->all();

        // Yalnızca değişen roller için yetki yükseltme denetimi yapılır
        foreach ($wanted->merge(HrmRole::whereIn('id', $current)->get())->unique('id') as $role) {
            $isChange = in_array($role->id, $current, true) !== $wanted->contains('id', $role->id);
            if ($isChange) {
                $this->assertCanGrant($role->isLocked() ? Catalog::permissionKeys() : ($role->permissions ?? []), 'roles');
            }
        }

        DB::transaction(function () use ($target, $wanted) {
            HrmRoleAssignment::where('membership_id', $target->id)->delete();

            foreach ($wanted as $role) {
                HrmRoleAssignment::create(['membership_id' => $target->id, 'hrm_role_id' => $role->id]);
            }
        });

        $this->audit->tenant('hrm.roles_assigned', 'Kullanıcının İK rolleri güncellendi.', $target, [
            'kullanici' => $target->user->name ?? null,
            'onceki_roller' => $current,
            'yeni_roller' => $wanted->pluck('id')->all(),
        ]);

        return redirect()->route('hrm.roles.index')->with('status', 'Roller kaydedildi.');
    }

    private function authorizeManage(Request $request): void
    {
        Gate::forUser($request->user('web'))->authorize('hrm', 'roller.manage');
    }

    /** @param array<int,string> $permissions */
    private function assertCanGrant(array $permissions, string $field): void
    {
        if ($this->access->isAdmin()) {
            return;
        }

        if (array_diff($permissions, $this->access->permissions())) {
            throw ValidationException::withMessages([$field => 'Sahip olmadığınız yetkileri içeren bir rolü değiştiremez ya da atayamazsınız.']);
        }
    }

    private function validated(Request $request, ?HrmRole $role): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('hrm_roles', 'name')->where('organization_id', $this->current->id())->ignore($role?->id)],
            'scope' => ['required', 'in:'.implode(',', array_keys(Catalog::SCOPE_LABELS))],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'in:'.implode(',', Catalog::permissionKeys())],
        ]);

        $permissions = array_values(array_unique($data['permissions'] ?? []));
        $this->assertCanGrant($permissions, 'permissions');

        return ['name' => $data['name'], 'scope' => $data['scope'], 'permissions' => $permissions];
    }
}
