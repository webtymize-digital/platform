<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Crm\Http\Controllers\Concerns\PreparesRecords;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\CrmOption;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\Exporter;
use Modules\Crm\Support\Notifier;

class CompanyController
{
    use PreparesRecords;

    private const SORTS = ['name' => 'Ada göre', 'new' => 'En yeni', 'updated' => 'Son güncellenen'];

    public function __construct(private CrmAccess $access, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $archived = $request->query('arsiv') === '1';

        $query = $this->filtered($request)->with(['category:id,name', 'sector:id,name', 'owner.user:id,name'])->withCount('contacts');

        return view('crm::companies.index', [
            'companies' => $query->paginate(25)->withQueryString(),
            'q' => $q, 'archived' => $archived, 'sorts' => self::SORTS,
            'categories' => CrmOption::where('type', CrmOption::TYPE_COMPANY_CATEGORY)->where('is_active', true)->orderBy('position')->orderBy('name')->get(),
            'sectors' => CrmOption::where('type', CrmOption::TYPE_SECTOR)->where('is_active', true)->orderBy('position')->orderBy('name')->get(),
            'owners' => $this->access->isAdmin() ? $this->access->assignableMemberships() : collect(),
            'canWrite' => $this->access->canWrite(),
        ]);
    }

    /** Liste filtrelerini uygular; liste sayfası ve dışa aktarma aynı sorguyu kullanır. */
    private function filtered(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $q = trim((string) $request->query('q', ''));
        $archived = $request->query('arsiv') === '1';
        $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query = $this->access->scope(Company::query())
            ->when($archived, fn ($x) => $x->whereNotNull('archived_at'), fn ($x) => $x->whereNull('archived_at'))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('name', $op, $this->like($q))
                ->orWhere('email', $op, $this->like($q))->orWhere('phone', $op, $this->like($q))->orWhere('website', $op, $this->like($q))))
            ->when($request->filled('kategori'), fn ($x) => $x->where('category_id', (int) $request->query('kategori')))
            ->when($request->filled('sektor'), fn ($x) => $x->where('sector_id', (int) $request->query('sektor')))
            ->when($request->filled('sehir'), fn ($x) => $x->where('city', $op, $this->like((string) $request->query('sehir'))))
            ->when($request->filled('sorumlu') && $this->access->isAdmin(), fn ($x) => $x->where('owner_membership_id', (int) $request->query('sorumlu')));
        $this->commonFilters($query, $request);

        match ($request->query('sirala')) {
            'new' => $query->orderByDesc('id'),
            'updated' => $query->orderByDesc('updated_at'),
            default => $query->orderBy('name'),
        };

        return $query;
    }

    /** Listedeki filtrelere göre CSV / Excel dışa aktarma. */
    public function export(Request $request)
    {
        return app(Exporter::class)->download('companies', $this->filtered($request), $request);
    }

    public function create(): View
    {
        abort_unless($this->access->canWrite(), 403);

        return view('crm::companies.form', $this->formData(new Company(['owner_membership_id' => $this->access->membershipId()])));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->canWrite(), 403);
        $data = $this->validated($request);
        if ($back = $this->duplicateGuard($request, $data['name'])) {
            return $back;
        }

        $company = Company::create($data + [
            'category_id' => $this->optionId($request, 'category_id', CrmOption::TYPE_COMPANY_CATEGORY),
            'sector_id' => $this->optionId($request, 'sector_id', CrmOption::TYPE_SECTOR),
            'owner_membership_id' => $this->ownerId($request, $this->access),
            'created_by_membership_id' => $this->access->membershipId(),
            'labels' => $this->labels($request),
        ]);
        $this->audit->tenant('crm.company.created', "Şirket oluşturuldu: {$company->name}", $company);
        app(Notifier::class)->recordAssigned('company', $company, $company->owner_membership_id, $this->access->membershipId());

        return redirect()->route('crm.companies.show', $company->id)->with('status', 'Şirket oluşturuldu.');
    }

    public function show(Request $request, int $company): View
    {
        $company = $this->find($company);
        $data = [
            'company' => $company->load(['category:id,name', 'sector:id,name', 'owner.user:id,name']),
            'contacts' => $this->access->scope($company->contacts()->getQuery())->whereNull('archived_at')->orderBy('first_name')->get(),
            'canEdit' => $this->access->canEdit($company),
            'isAdmin' => $this->access->isAdmin(),
        ];

        return $request->query('panel') === '1' ? view('crm::companies.panel', $data) : view('crm::companies.show', $data);
    }

    public function edit(int $company): View
    {
        $company = $this->find($company, true);

        return view('crm::companies.form', $this->formData($company));
    }

    public function update(Request $request, int $company): RedirectResponse
    {
        $company = $this->find($company, true);
        $data = $this->validated($request);
        if ($back = $this->duplicateGuard($request, $data['name'], $company->id)) {
            return $back;
        }

        $prevOwner = $company->owner_membership_id;
        $company->update($data + [
            'category_id' => $this->optionId($request, 'category_id', CrmOption::TYPE_COMPANY_CATEGORY),
            'sector_id' => $this->optionId($request, 'sector_id', CrmOption::TYPE_SECTOR),
            'owner_membership_id' => $this->ownerId($request, $this->access, $company->owner_membership_id),
            'labels' => $this->labels($request),
        ]);
        $this->audit->tenant('crm.company.updated', "Şirket güncellendi: {$company->name}", $company);
        if ($company->owner_membership_id !== $prevOwner) {
            app(Notifier::class)->recordAssigned('company', $company, $company->owner_membership_id, $this->access->membershipId());
        }

        return redirect()->route('crm.companies.show', $company->id)->with('status', 'Şirket güncellendi.');
    }

    public function archive(int $company): RedirectResponse
    {
        $company = $this->find($company, true);
        $company->update(['archived_at' => $company->archived_at ? null : now()]);
        $this->audit->tenant($company->archived_at ? 'crm.company.archived' : 'crm.company.restored', "Şirket ".($company->archived_at ? 'arşivlendi' : 'geri alındı').": {$company->name}", $company);

        return redirect()->route('crm.companies.index')->with('status', $company->archived_at ? 'Şirket arşivlendi.' : 'Şirket geri alındı.');
    }

    public function destroy(int $company): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $company = $this->find($company);
        $name = $company->name;
        $company->delete();
        $this->audit->tenant('crm.company.deleted', "Şirket silindi: {$name}");

        return redirect()->route('crm.companies.index')->with('status', 'Şirket silindi. Bağlı kişiler silinmedi.');
    }

    private function find(int $id, bool $forEdit = false): Company
    {
        $company = Company::findOrFail($id);
        abort_unless($forEdit ? $this->access->canEdit($company) : $this->access->canSee($company), 404);

        return $company;
    }

    private function formData(Company $company): array
    {
        return [
            'company' => $company,
            'categories' => CrmOption::where('type', CrmOption::TYPE_COMPANY_CATEGORY)->where('is_active', true)->orderBy('position')->orderBy('name')->get(),
            'sectors' => CrmOption::where('type', CrmOption::TYPE_SECTOR)->where('is_active', true)->orderBy('position')->orderBy('name')->get(),
            'owners' => $this->access->isAdmin() ? $this->access->assignableMemberships() : collect(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'website' => ['nullable', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:200'],
            'country' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /** Aynı isimde başka şirket varsa kullanıcıdan onay ister (aynı kişi yanlışlıkla iki kez eklenmesin). */
    private function duplicateGuard(Request $request, string $name, ?int $ignoreId = null): ?RedirectResponse
    {
        if ($request->boolean('yine_de')) {
            return null;
        }
        $exists = Company::whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();

        return $exists
            ? back()->withInput()->with('duplicate', "\"{$name}\" adında bir şirket zaten kayıtlı. Yine de eklemek için kutuyu işaretleyip tekrar kaydedin.")
            : null;
    }
}
