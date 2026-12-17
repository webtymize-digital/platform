<?php

namespace App\Admin\Http\Controllers;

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

    public function store(Request $request): RedirectResponse
    {
        $organization = Organization::create($this->validated($request));

        return redirect()->route('panel.organizations.edit', $organization)
            ->with('status', 'Firma oluşturuldu: '.$organization->subdomain.'.'.config('platform.domain'));
    }

    public function edit(Organization $organization): View
    {
        $members = Membership::withoutGlobalScope(OrganizationScope::class)
            ->with('user:id,name,email')
            ->where('organization_id', $organization->id)
            ->orderByRaw("case role when 'owner' then 0 when 'admin' then 1 else 2 end")
            ->get();

        return view('admin.organizations.form', compact('organization', 'members'));
    }

    public function update(Request $request, Organization $organization): RedirectResponse
    {
        $organization->update($this->validated($request, $organization));

        return redirect()->route('panel.organizations.edit', $organization)->with('status', 'Değişiklikler kaydedildi.');
    }

    private function validated(Request $request, ?Organization $organization = null): array
    {
        $request->merge(['subdomain' => Str::lower(trim((string) $request->input('subdomain')))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'subdomain' => ['required', 'string', new ValidSubdomain, Rule::unique('organizations', 'subdomain')->ignore($organization?->id)],
            'user_capacity' => ['required', 'integer', 'min:1', 'max:10000'],
            'status' => ['required', Rule::in([Organization::STATUS_ACTIVE, Organization::STATUS_SUSPENDED])],
        ], [
            'subdomain.unique' => 'Bu alt alan adı başka bir firmada kullanılıyor.',
        ], [
            'name' => 'firma adı', 'subdomain' => 'alt alan adı', 'user_capacity' => 'kullanıcı kapasitesi', 'status' => 'durum',
        ]);
    }
}
