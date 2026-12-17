<?php

namespace App\Admin\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Memberships\InvitationService;
use App\Core\Memberships\Models\Invitation;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Organizations\Rules\ValidSubdomain;
use App\Core\Tenancy\OrganizationScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Panel: firma listesi, oluşturma, düzenleme ve askıya alma. */
class OrganizationController
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('ara', ''));

        $organizations = Organization::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereRaw('lower(name) like ?', ['%'.mb_strtolower($search).'%'])
                ->orWhere('subdomain', 'like', '%'.Str::lower($search).'%')))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        // Panel tüm firmaları görür: global scope burada bilinçli olarak kaldırılır
        $memberCounts = Membership::withoutGlobalScope(OrganizationScope::class)
            ->whereIn('organization_id', $organizations->pluck('id'))
            ->where('status', Membership::STATUS_ACTIVE)
            ->selectRaw('organization_id, count(*) as total')
            ->groupBy('organization_id')
            ->pluck('total', 'organization_id');

        return view('admin.organizations.index', compact('organizations', 'memberCounts', 'search'));
    }

    public function create(): View
    {
        return view('admin.organizations.form', ['organization' => new Organization(['status' => 'active', 'user_capacity' => 5])]);
    }

    public function store(Request $request, InvitationService $invitations): RedirectResponse
    {
        $data = $this->validated($request, null, [
            'owner_email' => ['required', 'email', 'max:254'],
        ]);
        $ownerEmail = $data['owner_email'];
        unset($data['owner_email']);

        $organization = Organization::create($data);
        $invitations->invite($organization, $ownerEmail, Membership::ROLE_OWNER, ['invited_by_admin_id' => $request->user('admin')->id]);
        app(AuditLogger::class)->panel('organization.created', $organization->name.' firmasını oluşturdu ('.$organization->subdomain.'), sahip daveti: '.$ownerEmail, $organization, ['organization_id' => $organization->id]);

        return redirect()->route('panel.organizations.edit', $organization)
            ->with('status', 'Firma oluşturuldu ve '.$ownerEmail.' adresine sahip daveti gönderildi.');
    }

    public function edit(Organization $organization): View
    {
        $members = Membership::withoutGlobalScope(OrganizationScope::class)
            ->with('user:id,name,email')
            ->where('organization_id', $organization->id)
            ->orderByRaw("case role when 'owner' then 0 when 'admin' then 1 else 2 end")
            ->get();

        $invitations = Invitation::withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organization->id)
            ->latest('id')
            ->get();

        return view('admin.organizations.form', compact('organization', 'members', 'invitations'));
    }

    public function update(Request $request, Organization $organization): RedirectResponse
    {
        $organization->fill($this->validated($request, $organization));
        $changes = collect($organization->getDirty())->map(fn ($new, $key) => [$organization->getOriginal($key), $new])->all();
        $organization->save();

        if ($changes) {
            app(AuditLogger::class)->panel('organization.updated', $organization->name.' firmasını güncelledi ('.implode(', ', array_keys($changes)).')', $organization, ['organization_id' => $organization->id, 'changes' => $changes]);
        }

        return redirect()->route('panel.organizations.edit', $organization)->with('status', 'Değişiklikler kaydedildi.');
    }

    private function validated(Request $request, ?Organization $organization = null, array $extraRules = []): array
    {
        $request->merge(['subdomain' => Str::lower(trim((string) $request->input('subdomain')))]);
        if ($request->has('owner_email')) {
            $request->merge(['owner_email' => Str::lower(trim((string) $request->input('owner_email')))]);
        }

        return $request->validate($extraRules + [
            'name' => ['required', 'string', 'max:120'],
            'subdomain' => ['required', 'string', new ValidSubdomain, Rule::unique('organizations', 'subdomain')->ignore($organization?->id)],
            'user_capacity' => ['required', 'integer', 'min:1', 'max:10000'],
            'status' => ['required', Rule::in([Organization::STATUS_ACTIVE, Organization::STATUS_SUSPENDED])],
        ], [
            'subdomain.unique' => 'Bu alt alan adı başka bir firmada kullanılıyor.',
        ], [
            'name' => 'firma adı', 'subdomain' => 'alt alan adı', 'owner_email' => 'sahip e-postası', 'user_capacity' => 'kullanıcı kapasitesi', 'status' => 'durum',
        ]);
    }
}
