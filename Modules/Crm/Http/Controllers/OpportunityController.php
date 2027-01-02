<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Crm\Http\Controllers\Concerns\PreparesRecords;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\Contact;
use Modules\Crm\Models\Opportunity;
use Modules\Crm\Models\Pipeline;
use Modules\Crm\Models\Stage;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\Exporter;
use Modules\Crm\Support\Notifier;
use Modules\Crm\Support\CrmDefaults;
use Modules\Crm\Support\FieldRules;
use Modules\Crm\Models\CrmOption;

class OpportunityController
{
    use PreparesRecords;

    public const CURRENCIES = ['TRY' => '₺', 'USD' => '$', 'EUR' => '€'];

    public function __construct(private CrmAccess $access, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        CrmDefaults::ensure();
        $q = trim((string) $request->query('q', ''));
        $archived = $request->query('arsiv') === '1';
        $board = $request->query('gorunum', 'pano') !== 'liste';
        $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $pipelines = Pipeline::with('stages')->orderBy('position')->orderBy('id')->get();
        $pipeline = $pipelines->firstWhere('id', (int) $request->query('hat')) ?? $pipelines->firstWhere('is_default', true) ?? $pipelines->first();

        $query = $this->filtered($request, $pipeline?->id, $board)->with(['stage:id,name,kind', 'company:id,name', 'contact:id,first_name,last_name', 'owner.user:id,name']);

        $data = [
            'pipelines' => $pipelines, 'pipeline' => $pipeline, 'q' => $q, 'archived' => $archived, 'board' => $board,
            'owners' => $this->access->isAdmin() ? $this->access->assignableMemberships() : collect(),
            'canWrite' => $this->access->canWrite(),
        ];

        if ($board) {
            $cards = $query->limit(500)->get()->groupBy('stage_id');
            $data['cards'] = $cards;
        } else {
            $data['opportunities'] = $query->paginate(25)->withQueryString();
        }

        return view('crm::opportunities.index', $data);
    }

    /** Liste filtrelerini uygular; liste sayfası ve dışa aktarma aynı sorguyu kullanır. */
    private function filtered(Request $request, ?int $pipelineId, bool $board): \Illuminate\Database\Eloquent\Builder
    {
        $q = trim((string) $request->query('q', ''));
        $archived = $request->query('arsiv') === '1';
        $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query = $this->access->scope(Opportunity::query())
            ->where('pipeline_id', $pipelineId)
            ->when($archived, fn ($x) => $x->whereNotNull('archived_at'), fn ($x) => $x->whereNull('archived_at'))
            ->when($q !== '', fn ($x) => $x->where('name', $op, $this->like($q)))
            ->when($request->filled('sorumlu') && $this->access->isAdmin(), fn ($x) => $x->where('owner_membership_id', (int) $request->query('sorumlu')))
            ->when(! $board && $request->filled('asama'), fn ($x) => $x->where('stage_id', (int) $request->query('asama')))
            ->orderByDesc('id');
        $this->commonFilters($query, $request, false); // fırsatlarda etiket yok

        return $query;
    }

    public function export(Request $request)
    {
        CrmDefaults::ensure();
        $pipelines = Pipeline::orderBy('position')->orderBy('id')->get();
        $pipeline = $pipelines->firstWhere('id', (int) $request->query('hat')) ?? $pipelines->firstWhere('is_default', true) ?? $pipelines->first();

        return app(Exporter::class)->download('opportunities', $this->filtered($request, $pipeline?->id, false), $request);
    }

    public function create(Request $request): View
    {
        abort_unless($this->access->canWrite(), 403);
        CrmDefaults::ensure();
        $opp = new Opportunity(['owner_membership_id' => $this->access->membershipId(), 'currency' => 'TRY']);
        $pipelines = Pipeline::with('stages')->orderBy('position')->get();
        $default = $pipelines->firstWhere('id', (int) $request->query('hat')) ?? $pipelines->firstWhere('is_default', true) ?? $pipelines->first();
        $opp->pipeline_id = $default?->id;
        $opp->stage_id = $default?->stages->first()?->id;
        if ($request->filled('sirket') && $this->canSeeCompany((int) $request->query('sirket'))) {
            $opp->company_id = (int) $request->query('sirket');
        }
        if ($request->filled('kisi') && $this->canSeeContact((int) $request->query('kisi'))) {
            $opp->contact_id = (int) $request->query('kisi');
        }

        return view('crm::opportunities.form', $this->formData($opp));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->canWrite(), 403);
        CrmDefaults::ensure();
        [$data, $stage] = $this->validated($request);

        $opp = Opportunity::create($data + [
            'company_id' => $this->visibleCompanyId($request),
            'contact_id' => $this->visibleContactId($request),
            'owner_membership_id' => $this->ownerId($request, $this->access),
            'created_by_membership_id' => $this->access->membershipId(),
            'closed_at' => $stage->isClosed() ? now() : null,
        ]);
        $this->audit->tenant('crm.opportunity.created', "Fırsat oluşturuldu: {$opp->name}", $opp);
        app(Notifier::class)->recordAssigned('opportunity', $opp, $opp->owner_membership_id, $this->access->membershipId());

        return redirect()->route('crm.opportunities.show', $opp->id)->with('status', 'Fırsat oluşturuldu.');
    }

    public function show(Request $request, int $opportunity): View
    {
        $opp = $this->find($opportunity)->load(['pipeline:id,name', 'stage:id,name,kind', 'company:id,name', 'contact:id,first_name,last_name', 'owner.user:id,name', 'lead:id,first_name,last_name']);
        $data = [
            'opp' => $opp,
            'stages' => Stage::where('pipeline_id', $opp->pipeline_id)->orderBy('position')->get(),
            'canEdit' => $this->access->canEdit($opp),
            'isAdmin' => $this->access->isAdmin(),
        ];

        return $request->query('panel') === '1' ? view('crm::opportunities.panel', $data) : view('crm::opportunities.show', $data);
    }

    public function edit(int $opportunity): View
    {
        CrmDefaults::ensure();

        return view('crm::opportunities.form', $this->formData($this->find($opportunity, true)));
    }

    public function update(Request $request, int $opportunity): RedirectResponse
    {
        CrmDefaults::ensure();
        $opp = $this->find($opportunity, true);
        [$data, $stage] = $this->validated($request);

        $prevOwner = $opp->owner_membership_id;
        $prevStage = $opp->stage_id;
        $opp->update($data + [
            'company_id' => $request->has('company_id') ? $this->visibleCompanyId($request) : $opp->company_id,
            'contact_id' => $request->has('contact_id') ? $this->visibleContactId($request) : $opp->contact_id,
            'owner_membership_id' => $this->ownerId($request, $this->access, $opp->owner_membership_id),
            'closed_at' => $stage->isClosed() ? ($opp->closed_at ?? now()) : null,
        ]);
        $this->audit->tenant('crm.opportunity.updated', "Fırsat güncellendi: {$opp->name}", $opp);
        if ($opp->stage_id !== $prevStage) {
            app(Notifier::class)->recordChanged('opportunity', $opp, $opp->owner_membership_id, $this->access->membershipId(), 'aşama: '.$stage->name);
        }
        if ($opp->owner_membership_id !== $prevOwner) {
            app(Notifier::class)->recordAssigned('opportunity', $opp, $opp->owner_membership_id, $this->access->membershipId());
        }

        return redirect()->route('crm.opportunities.show', $opp->id)->with('status', 'Fırsat güncellendi.');
    }

    /** Pano üzerinde sürükle-bırak ya da aşama menüsü: fırsatı aynı hattın başka bir aşamasına taşır. */
    public function move(Request $request, int $opportunity): JsonResponse|RedirectResponse
    {
        $opp = $this->find($opportunity, true);
        $stage = Stage::where('pipeline_id', $opp->pipeline_id)->whereKey((int) $request->input('stage_id'))->first();
        abort_if($stage === null, 422, 'Geçersiz aşama.');

        $moved = (int) $opp->stage_id !== $stage->id;
        $opp->update(['stage_id' => $stage->id, 'closed_at' => $stage->isClosed() ? ($opp->closed_at ?? now()) : null]);
        $this->audit->tenant('crm.opportunity.moved', "Fırsat taşındı: {$opp->name} → {$stage->name}", $opp);
        if ($moved) {
            app(Notifier::class)->recordChanged('opportunity', $opp, $opp->owner_membership_id, $this->access->membershipId(), 'aşama: '.$stage->name);
        }

        return $request->expectsJson() || $request->ajax()
            ? response()->json(['ok' => true, 'stage' => $stage->name])
            : back()->with('status', 'Aşama güncellendi.');
    }

    public function archive(int $opportunity): RedirectResponse
    {
        $opp = $this->find($opportunity, true);
        $opp->update(['archived_at' => $opp->archived_at ? null : now()]);
        $this->audit->tenant($opp->archived_at ? 'crm.opportunity.archived' : 'crm.opportunity.restored', 'Fırsat '.($opp->archived_at ? 'arşivlendi' : 'geri alındı').": {$opp->name}", $opp);

        return redirect()->route('crm.opportunities.index')->with('status', $opp->archived_at ? 'Fırsat arşivlendi.' : 'Fırsat geri alındı.');
    }

    public function destroy(int $opportunity): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $opp = $this->find($opportunity);
        $name = $opp->name;
        $opp->delete();
        $this->audit->tenant('crm.opportunity.deleted', "Fırsat silindi: {$name}");

        return redirect()->route('crm.opportunities.index')->with('status', 'Fırsat silindi.');
    }

    private function find(int $id, bool $forEdit = false): Opportunity
    {
        $opp = Opportunity::findOrFail($id);
        abort_unless($forEdit ? $this->access->canEdit($opp) : $this->access->canSee($opp), 404);

        return $opp;
    }

    private function canSeeCompany(int $id): bool
    {
        $c = Company::find($id);

        return $c !== null && $this->access->canSee($c);
    }

    private function canSeeContact(int $id): bool
    {
        $c = Contact::find($id);

        return $c !== null && $this->access->canSee($c);
    }

    private function formData(Opportunity $opp): array
    {
        return [
            'opp' => $opp,
            'pipelines' => Pipeline::with('stages')->orderBy('position')->get(),
            'companies' => $this->access->scope(Company::query())->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'contacts' => $this->access->scope(Contact::query())->whereNull('archived_at')->orderBy('first_name')->get(),
            'owners' => $this->access->isAdmin() ? $this->access->assignableMemberships() : collect(),
            'currencies' => self::CURRENCIES,
            'sources' => CrmOption::where('type', CrmOption::TYPE_LEAD_SOURCE)->where('is_active', true)->orderBy('position')->get(),
        ];
    }

    /** @return array{0: array, 1: Stage} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'pipeline_id' => ['required', 'integer'],
            'stage_id' => ['required', 'integer'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'currency' => ['required', 'in:'.implode(',', array_keys(self::CURRENCIES))],
            'expected_close_date' => ['nullable', 'date'],
            'probability' => ['nullable', 'integer', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        app(FieldRules::class)->enforce('opportunity', $request);
        $stage = Stage::where('pipeline_id', (int) $data['pipeline_id'])->whereKey((int) $data['stage_id'])->first();
        abort_if($stage === null, 422, 'Geçersiz satış hattı ya da aşama.');
        $data['source_id'] = $this->optionId($request, 'source_id', CrmOption::TYPE_LEAD_SOURCE);
        if (array_key_exists('probability', $data)) {
            $data['probability'] = ($data['probability'] ?? '') === '' ? null : (int) $data['probability'];
        }
        if (! $request->has('source_id')) {
            unset($data['source_id']);
        }
        if (array_key_exists('amount', $data)) {
            $data['amount'] = $data['amount'] === null || $data['amount'] === '' ? null : $data['amount'];
        }

        return [$data, $stage];
    }
}
