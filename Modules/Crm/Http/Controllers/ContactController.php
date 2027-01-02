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
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\Exporter;
use Modules\Crm\Support\Notifier;

class ContactController
{
    use PreparesRecords;

    public function __construct(private CrmAccess $access, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $archived = $request->query('arsiv') === '1';

        $query = $this->filtered($request)->with(['company:id,name', 'owner.user:id,name']);

        return view('crm::contacts.index', [
            'contacts' => $query->paginate(25)->withQueryString(),
            'q' => $q, 'archived' => $archived,
            'companies' => $this->access->scope(Company::query())->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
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

        $query = $this->access->scope(Contact::query())
            ->when($archived, fn ($x) => $x->whereNotNull('archived_at'), fn ($x) => $x->whereNull('archived_at'))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('first_name', $op, $this->like($q))->orWhere('last_name', $op, $this->like($q))
                ->orWhere('email', $op, $this->like($q))->orWhere('phone', $op, $this->like($q))))
            ->when($request->filled('sirket'), fn ($x) => $x->where('company_id', (int) $request->query('sirket')))
            ->when($request->filled('sehir'), fn ($x) => $x->where('city', $op, $this->like((string) $request->query('sehir'))))
            ->when($request->filled('sorumlu') && $this->access->isAdmin(), fn ($x) => $x->where('owner_membership_id', (int) $request->query('sorumlu')));
        $this->commonFilters($query, $request);

        match ($request->query('sirala')) {
            'new' => $query->orderByDesc('id'),
            'updated' => $query->orderByDesc('updated_at'),
            default => $query->orderBy('first_name')->orderBy('last_name'),
        };

        return $query;
    }

    public function export(Request $request)
    {
        return app(Exporter::class)->download('contacts', $this->filtered($request), $request);
    }

    public function create(Request $request): View
    {
        abort_unless($this->access->canWrite(), 403);
        $contact = new Contact(['owner_membership_id' => $this->access->membershipId()]);
        if ($request->filled('sirket') && $this->visibleCompany((int) $request->query('sirket'))) {
            $contact->company_id = (int) $request->query('sirket');
        }

        return view('crm::contacts.form', $this->formData($contact));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->canWrite(), 403);
        $data = $this->validated($request);
        if ($back = $this->duplicateGuard($request, $data)) {
            return $back;
        }

        $contact = Contact::create($data + [
            'company_id' => $this->companyId($request),
            'owner_membership_id' => $this->ownerId($request, $this->access),
            'created_by_membership_id' => $this->access->membershipId(),
            'labels' => $this->labels($request),
        ]);
        $this->audit->tenant('crm.contact.created', "Kişi oluşturuldu: {$contact->fullName()}", $contact);
        app(Notifier::class)->recordAssigned('contact', $contact, $contact->owner_membership_id, $this->access->membershipId());

        return redirect()->route('crm.contacts.show', $contact->id)->with('status', 'Kişi oluşturuldu.');
    }

    public function show(Request $request, int $contact): View
    {
        $contact = $this->find($contact);
        $data = [
            'contact' => $contact->load(['company:id,name', 'owner.user:id,name']),
            'canEdit' => $this->access->canEdit($contact),
            'isAdmin' => $this->access->isAdmin(),
        ];

        return $request->query('panel') === '1' ? view('crm::contacts.panel', $data) : view('crm::contacts.show', $data);
    }

    public function edit(int $contact): View
    {
        return view('crm::contacts.form', $this->formData($this->find($contact, true)));
    }

    public function update(Request $request, int $contact): RedirectResponse
    {
        $contact = $this->find($contact, true);
        $data = $this->validated($request);
        if ($back = $this->duplicateGuard($request, $data, $contact->id)) {
            return $back;
        }

        $prevOwner = $contact->owner_membership_id;
        $contact->update($data + [
            'company_id' => $this->companyId($request),
            'owner_membership_id' => $this->ownerId($request, $this->access, $contact->owner_membership_id),
            'labels' => $this->labels($request),
        ]);
        $this->audit->tenant('crm.contact.updated', "Kişi güncellendi: {$contact->fullName()}", $contact);
        if ($contact->owner_membership_id !== $prevOwner) {
            app(Notifier::class)->recordAssigned('contact', $contact, $contact->owner_membership_id, $this->access->membershipId());
        }

        return redirect()->route('crm.contacts.show', $contact->id)->with('status', 'Kişi güncellendi.');
    }

    public function archive(int $contact): RedirectResponse
    {
        $contact = $this->find($contact, true);
        $contact->update(['archived_at' => $contact->archived_at ? null : now()]);
        $this->audit->tenant($contact->archived_at ? 'crm.contact.archived' : 'crm.contact.restored', "Kişi ".($contact->archived_at ? 'arşivlendi' : 'geri alındı').": {$contact->fullName()}", $contact);

        return redirect()->route('crm.contacts.index')->with('status', $contact->archived_at ? 'Kişi arşivlendi.' : 'Kişi geri alındı.');
    }

    public function destroy(int $contact): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $contact = $this->find($contact);
        $name = $contact->fullName();
        $contact->delete();
        $this->audit->tenant('crm.contact.deleted', "Kişi silindi: {$name}");

        return redirect()->route('crm.contacts.index')->with('status', 'Kişi silindi.');
    }

    private function find(int $id, bool $forEdit = false): Contact
    {
        $contact = Contact::findOrFail($id);
        abort_unless($forEdit ? $this->access->canEdit($contact) : $this->access->canSee($contact), 404);

        return $contact;
    }

    private function visibleCompany(int $id): bool
    {
        $company = Company::find($id);

        return $company !== null && $this->access->canSee($company);
    }

    /** Bağlı şirket isteğe bağlıdır; seçilirse kullanıcının görebildiği bir şirket olmalıdır. */
    private function companyId(Request $request): ?int
    {
        $id = $request->input('company_id');
        if ($id === null || $id === '') {
            return null;
        }
        abort_unless($this->visibleCompany((int) $id), 422, 'Geçersiz şirket.');

        return (int) $id;
    }

    private function formData(Contact $contact): array
    {
        return [
            'contact' => $contact,
            'companies' => $this->access->scope(Company::query())->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'owners' => $this->access->isAdmin() ? $this->access->assignableMemberships() : collect(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:200'],
            'phone' => ['nullable', 'string', 'max:60'],
            'alt_contact' => ['nullable', 'string', 'max:200'],
            'country' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /** Aynı e-posta ya da aynı ad-soyadla başka kişi varsa onay ister. */
    private function duplicateGuard(Request $request, array $data, ?int $ignoreId = null): ?RedirectResponse
    {
        if ($request->boolean('yine_de')) {
            return null;
        }
        $query = Contact::query()->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->where(function ($q) use ($data) {
            $q->where(fn ($w) => $w->whereRaw('lower(first_name) = ?', [mb_strtolower($data['first_name'])])->whereRaw("lower(coalesce(last_name, '')) = ?", [mb_strtolower($data['last_name'] ?? '')]));
            if (! empty($data['email'])) {
                $q->orWhereRaw('lower(email) = ?', [mb_strtolower($data['email'])]);
            }
        });

        return $query->exists()
            ? back()->withInput()->with('duplicate', 'Aynı ad-soyad ya da e-posta ile bir kişi zaten kayıtlı. Yine de eklemek için kutuyu işaretleyip tekrar kaydedin.')
            : null;
    }
}
