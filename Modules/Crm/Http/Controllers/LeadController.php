<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Crm\Http\Controllers\Concerns\PreparesRecords;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\Contact;
use Modules\Crm\Models\CrmOption;
use Modules\Crm\Models\Lead;
use Modules\Crm\Models\Opportunity;
use Modules\Crm\Models\Pipeline;
use Modules\Crm\Models\Stage;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\Exporter;
use Modules\Crm\Support\Notifier;
use Modules\Crm\Support\CrmDefaults;
use Modules\Crm\Support\FieldRules;

class LeadController
{
    use PreparesRecords;

    public function __construct(private CrmAccess $access, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        CrmDefaults::ensure();
        $q = trim((string) $request->query('q', ''));
        $archived = $request->query('arsiv') === '1';
        $durum = (string) $request->query('durum', '');

        $query = $this->filtered($request)->with(['source:id,name', 'status:id,name', 'owner.user:id,name']);

        return view('crm::leads.index', [
            'leads' => $query->paginate(25)->withQueryString(),
            'q' => $q, 'archived' => $archived, 'durum' => $durum,
            'statuses' => $this->options(CrmOption::TYPE_LEAD_STATUS), 'sources' => $this->options(CrmOption::TYPE_LEAD_SOURCE),
            'owners' => $this->access->isAdmin() ? $this->access->assignableMemberships() : collect(),
            'canWrite' => $this->access->canWrite(),
        ]);
    }

    /** Liste filtrelerini uygular; liste sayfası ve dışa aktarma aynı sorguyu kullanır. */
    private function filtered(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $q = trim((string) $request->query('q', ''));
        $archived = $request->query('arsiv') === '1';
        $durum = (string) $request->query('durum', '');
        $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query = $this->access->scope(Lead::query())
            ->when($archived, fn ($x) => $x->whereNotNull('archived_at'), fn ($x) => $x->whereNull('archived_at'))
            ->when($durum === 'cevrilen', fn ($x) => $x->whereNotNull('converted_at'))
            ->when($durum === '' , fn ($x) => $x->whereNull('converted_at'))
            ->when($durum !== '' && $durum !== 'cevrilen', fn ($x) => $x->whereNull('converted_at')->where('status_id', (int) $durum))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('first_name', $op, $this->like($q))->orWhere('last_name', $op, $this->like($q))
                ->orWhere('company_name', $op, $this->like($q))->orWhere('email', $op, $this->like($q))->orWhere('phone', $op, $this->like($q))))
            ->when($request->filled('kaynak'), fn ($x) => $x->where('source_id', (int) $request->query('kaynak')))
            ->when($request->filled('sorumlu') && $this->access->isAdmin(), fn ($x) => $x->where('owner_membership_id', (int) $request->query('sorumlu')))
            ->orderByDesc('id');
        $this->commonFilters($query, $request);

        return $query;
    }

    public function export(Request $request)
    {
        return app(Exporter::class)->download('leads', $this->filtered($request), $request);
    }

    public function create(): View
    {
        abort_unless($this->access->canWrite(), 403);
        CrmDefaults::ensure();

        return view('crm::leads.form', $this->formData(new Lead(['owner_membership_id' => $this->access->membershipId()])));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->canWrite(), 403);
        CrmDefaults::ensure();
        $data = $this->validated($request);

        $lead = Lead::create($data + [
            'source_id' => $this->optionId($request, 'source_id', CrmOption::TYPE_LEAD_SOURCE),
            'status_id' => $this->statusId($request) ?? $this->defaultStatusId(),
            'owner_membership_id' => $this->ownerId($request, $this->access),
            'created_by_membership_id' => $this->access->membershipId(),
            'labels' => $this->labels($request),
        ]);
        $this->audit->tenant('crm.lead.created', "Potansiyel oluşturuldu: {$lead->fullName()}", $lead);
        app(Notifier::class)->recordAssigned('lead', $lead, $lead->owner_membership_id, $this->access->membershipId());

        return redirect()->route('crm.leads.show', $lead->id)->with('status', 'Potansiyel oluşturuldu.');
    }

    public function show(Request $request, int $lead): View
    {
        CrmDefaults::ensure();
        $lead = $this->find($lead)->load(['source:id,name', 'status:id,name', 'owner.user:id,name']);
        $pipelines = Pipeline::with('stages')->orderBy('position')->get();
        $data = [
            'lead' => $lead,
            'canEdit' => $this->access->canEdit($lead),
            'isAdmin' => $this->access->isAdmin(),
            'pipelines' => $pipelines,
            'companies' => $this->access->scope(Company::query())->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'contacts' => $this->access->scope(Contact::query())->whereNull('archived_at')->orderBy('first_name')->get(),
            'convertedOpportunity' => $lead->converted_opportunity_id ? Opportunity::find($lead->converted_opportunity_id) : null,
            'convertedContact' => $lead->converted_contact_id ? Contact::find($lead->converted_contact_id) : null,
            'convertedCompany' => $lead->converted_company_id ? Company::find($lead->converted_company_id) : null,
        ];

        return $request->query('panel') === '1' ? view('crm::leads.panel', $data) : view('crm::leads.show', $data);
    }

    public function edit(int $lead): View
    {
        CrmDefaults::ensure();

        return view('crm::leads.form', $this->formData($this->find($lead, true)));
    }

    public function update(Request $request, int $lead): RedirectResponse
    {
        CrmDefaults::ensure();
        $lead = $this->find($lead, true);
        $data = $this->validated($request);

        $prevOwner = $lead->owner_membership_id;
        $lead->update($data + [
            'source_id' => $request->has('source_id') ? $this->optionId($request, 'source_id', CrmOption::TYPE_LEAD_SOURCE) : $lead->source_id,
            'status_id' => $lead->isConverted() ? $lead->status_id : ($this->statusId($request) ?? $lead->status_id),
            'owner_membership_id' => $this->ownerId($request, $this->access, $lead->owner_membership_id),
            'labels' => $this->labels($request),
        ]);
        $this->audit->tenant('crm.lead.updated', "Potansiyel güncellendi: {$lead->fullName()}", $lead);
        if ($lead->owner_membership_id !== $prevOwner) {
            app(Notifier::class)->recordAssigned('lead', $lead, $lead->owner_membership_id, $this->access->membershipId());
        }

        return redirect()->route('crm.leads.show', $lead->id)->with('status', 'Potansiyel güncellendi.');
    }

    public function archive(int $lead): RedirectResponse
    {
        $lead = $this->find($lead, true);
        $lead->update(['archived_at' => $lead->archived_at ? null : now()]);
        $this->audit->tenant($lead->archived_at ? 'crm.lead.archived' : 'crm.lead.restored', 'Potansiyel '.($lead->archived_at ? 'arşivlendi' : 'geri alındı').": {$lead->fullName()}", $lead);

        return redirect()->route('crm.leads.index')->with('status', $lead->archived_at ? 'Potansiyel arşivlendi.' : 'Potansiyel geri alındı.');
    }

    public function destroy(int $lead): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $lead = $this->find($lead);
        $name = $lead->fullName();
        $lead->delete();
        $this->audit->tenant('crm.lead.deleted', "Potansiyel silindi: {$name}");

        return redirect()->route('crm.leads.index')->with('status', 'Potansiyel silindi.');
    }

    /**
     * Potansiyeli çevirir: kişi ve şirket mevcut olandan seçilir ya da yeni oluşturulur, istenirse fırsat açılır.
     * Potansiyel silinmez; "Çevrildi" durumuna geçer ve oluşan kayıtlara bağlanır (geçmiş korunur).
     */
    public function convert(Request $request, int $lead): RedirectResponse
    {
        CrmDefaults::ensure();
        $lead = $this->find($lead, true);
        if ($lead->isConverted()) {
            return back()->with('error', 'Bu potansiyel zaten çevrilmiş.');
        }

        $request->validate([
            'contact_mode' => ['required', 'in:new,existing,none'],
            'company_mode' => ['required', 'in:new,existing,none'],
            'company_name' => ['nullable', 'string', 'max:200'],
            'opp_name' => ['nullable', 'string', 'max:200'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ]);

        $companyMode = $request->input('company_mode');
        $contactMode = $request->input('contact_mode');
        $companyName = trim((string) ($request->input('company_name') ?: $lead->company_name));

        if ($companyMode === 'new' && $companyName === '') {
            return back()->withInput()->with('error', 'Yeni şirket için şirket adı girin.');
        }
        if ($companyMode === 'existing') {
            $existingCompanyId = $this->visibleCompanyId($request);
            if ($existingCompanyId === null) {
                return back()->withInput()->with('error', 'Mevcut şirketi seçin.');
            }
        }
        if ($contactMode === 'existing') {
            $existingContactId = $this->visibleContactId($request);
            if ($existingContactId === null) {
                return back()->withInput()->with('error', 'Mevcut kişiyi seçin.');
            }
        }

        // Yinelenen kayıt denetimi: aynı e-posta / aynı şirket adı varsa kullanıcıdan onay istenir
        if (! $request->boolean('yine_de')) {
            if ($contactMode === 'new' && $lead->email && Contact::whereRaw('lower(email) = ?', [mb_strtolower($lead->email)])->exists()) {
                return back()->withInput()->with('duplicate', 'Aynı e-postaya sahip bir kişi zaten kayıtlı. "Mevcut kişi" seçeneğini kullanın ya da yine de yeni oluşturmak için kutuyu işaretleyin.');
            }
            if ($companyMode === 'new' && Company::whereRaw('lower(name) = ?', [mb_strtolower($companyName)])->exists()) {
                return back()->withInput()->with('duplicate', 'Aynı adlı bir şirket zaten kayıtlı. "Mevcut şirket" seçeneğini kullanın ya da yine de yeni oluşturmak için kutuyu işaretleyin.');
            }
        }

        $createOpp = $request->boolean('create_opportunity');
        $stage = null;
        if ($createOpp) {
            $stage = Stage::where('pipeline_id', (int) $request->input('pipeline_id'))->whereKey((int) $request->input('stage_id'))->first();
            if ($stage === null) {
                return back()->withInput()->with('error', 'Fırsat için satış hattı ve aşama seçin.');
            }
        }

        $me = $this->access->membershipId();
        $convertedStatus = CrmOption::where('type', CrmOption::TYPE_LEAD_STATUS)->where('flag', CrmOption::FLAG_CONVERTED)->first();

        DB::transaction(function () use ($request, $lead, $companyMode, $contactMode, $companyName, $createOpp, $stage, $me, $convertedStatus, &$company, &$contact, &$opportunity) {
            $owner = $lead->owner_membership_id ?? $me;

            $company = match ($companyMode) {
                'new' => Company::create(['name' => $companyName, 'email' => null, 'phone' => null, 'owner_membership_id' => $owner, 'created_by_membership_id' => $me]),
                'existing' => Company::find($this->visibleCompanyId($request)),
                default => null,
            };
            $contact = match ($contactMode) {
                'new' => Contact::create([
                    'first_name' => $lead->first_name, 'last_name' => $lead->last_name, 'email' => $lead->email, 'phone' => $lead->phone,
                    'company_id' => $company?->id, 'owner_membership_id' => $owner, 'created_by_membership_id' => $me, 'labels' => $lead->labels, 'notes' => $lead->notes,
                ]),
                'existing' => Contact::find($this->visibleContactId($request)),
                default => null,
            };
            $opportunity = null;
            if ($createOpp) {
                $opportunity = Opportunity::create([
                    'name' => trim((string) $request->input('opp_name')) ?: ($company?->name ?? $lead->fullName()),
                    'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id,
                    'amount' => $request->filled('amount') ? $request->input('amount') : null,
                    'company_id' => $company?->id, 'contact_id' => $contact?->id, 'lead_id' => $lead->id,
                    'owner_membership_id' => $owner, 'created_by_membership_id' => $me,
                    'closed_at' => $stage->isClosed() ? now() : null,
                ]);
            }
            $lead->update([
                'converted_at' => now(), 'status_id' => $convertedStatus?->id ?? $lead->status_id,
                'converted_contact_id' => $contact?->id, 'converted_company_id' => $company?->id, 'converted_opportunity_id' => $opportunity?->id,
            ]);
        });

        $this->audit->tenant('crm.lead.converted', "Potansiyel çevrildi: {$lead->fullName()}", $lead);

        return redirect()->route('crm.leads.show', $lead->id)->with('status', 'Potansiyel çevrildi.');
    }

    private function find(int $id, bool $forEdit = false): Lead
    {
        $lead = Lead::findOrFail($id);
        abort_unless($forEdit ? $this->access->canEdit($lead) : $this->access->canSee($lead), 404);

        return $lead;
    }

    private function options(string $type)
    {
        return CrmOption::where('type', $type)->where('is_active', true)->orderBy('position')->orderBy('name')->get();
    }

    private function formData(Lead $lead): array
    {
        return [
            'lead' => $lead,
            'sources' => $this->options(CrmOption::TYPE_LEAD_SOURCE),
            // "Çevrildi" durumu yalnızca çevirme işlemiyle atanır
            'statuses' => $this->options(CrmOption::TYPE_LEAD_STATUS)->where('flag', '!=', CrmOption::FLAG_CONVERTED)->values(),
            'owners' => $this->access->isAdmin() ? $this->access->assignableMemberships() : collect(),
        ];
    }

    private function statusId(Request $request): ?int
    {
        $id = $this->optionId($request, 'status_id', CrmOption::TYPE_LEAD_STATUS);
        if ($id !== null && CrmOption::whereKey($id)->where('flag', CrmOption::FLAG_CONVERTED)->exists()) {
            abort(422, 'Çevrildi durumu yalnızca çevirme işlemiyle atanır.');
        }

        return $id;
    }

    private function defaultStatusId(): ?int
    {
        return CrmOption::where('type', CrmOption::TYPE_LEAD_STATUS)->where('is_active', true)->whereNull('flag')->orderBy('position')->value('id');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'company_name' => ['nullable', 'string', 'max:200'],
            'email' => ['nullable', 'email', 'max:200'],
            'phone' => ['nullable', 'string', 'max:60'],
            'interest' => ['nullable', 'string', 'max:200'],
            'last_contact_on' => ['nullable', 'date'],
            'next_follow_up_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        app(FieldRules::class)->enforce('lead', $request);

        return $data;
    }
}
