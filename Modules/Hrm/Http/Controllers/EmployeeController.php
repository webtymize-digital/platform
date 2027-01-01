<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Files\FileStorage;
use App\Core\Files\Models\StoredFile;
use App\Core\Memberships\Models\Membership;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmBranch;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmDocument;
use Modules\Hrm\Models\HrmDocumentCategory;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmEmployeeHistory;
use Modules\Hrm\Models\HrmJobTitle;
use Modules\Hrm\Models\HrmPosition;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\EmployeeNumbers;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\Response;

/**
 * Modül 1: Personel kayıtları. Rota: /ik/personel
 *
 * Güvenlik kuralları:
 *  - Kayıtlar rolün kapsamına göre (tüm personel / kendi departmanı / kendisi) sınırlanır; kapsam dışı kayıt 404 verir.
 *  - Kimlik no ve iletişim bilgileri ilgili alan yetkisi olmayana gösterilmez, yazılmaz, dışa aktarılmaz.
 *  - İş bilgilerini (departman, yönetici, durum, hesap bağlama…) yalnızca "tüm personel" kapsamındaki roller değiştirir.
 *  - Kimlik no işlem kaydına yazılmaz; veritabanında şifreli durur.
 */
class EmployeeController
{
    use AuthorizesHrm;

    private const PERSONAL = ['first_name', 'last_name', 'birth_date', 'gender', 'nationality', 'marital_status'];
    private const CONTACT = ['phone', 'email', 'address', 'emergency_name', 'emergency_phone'];

    /** Geçmişi tutulan alanlar: sütun => [geçmiş alanı] */
    private const TRACKED = [
        'department_id' => 'department',
        'position_id' => 'position',
        'job_title_id' => 'job_title',
        'branch_id' => 'branch',
        'manager_id' => 'manager',
        'employment_type' => 'employment_type',
    ];

    private const FIELD_LABELS = [
        'first_name' => 'Ad', 'last_name' => 'Soyad', 'birth_date' => 'Doğum tarihi', 'gender' => 'Cinsiyet', 'nationality' => 'Uyruk',
        'marital_status' => 'Medeni durum', 'national_id' => 'Kimlik no', 'phone' => 'Telefon', 'email' => 'E-posta', 'address' => 'Adres',
        'emergency_name' => 'Acil durum kişisi', 'emergency_phone' => 'Acil durum telefonu', 'hire_date' => 'İşe giriş tarihi',
        'department_id' => 'Departman', 'position_id' => 'Pozisyon', 'job_title_id' => 'İş unvanı', 'branch_id' => 'Şube', 'manager_id' => 'Yönetici',
        'employment_type' => 'Çalışma türü', 'probation_end_date' => 'Deneme süresi bitişi', 'contract_end_date' => 'Sözleşme bitişi',
        'membership_id' => 'Kullanıcı hesabı', 'employee_number' => 'Personel numarası',
    ];

    /** Değeri işlem kaydına yazılmayan (yalnızca "değişti" denen) alanlar */
    private const SENSITIVE = ['national_id', 'phone', 'email', 'address', 'emergency_name', 'emergency_phone', 'birth_date'];

    public function __construct(
        private CurrentOrganization $current,
        private HrmAccess $access,
        private EmployeeAccess $scope,
        private HrmSettings $settings,
        private AuditLogger $audit,
        private FileStorage $files,
    ) {}

    // ── Liste ve dışa aktarma ──

    public function index(Request $request): View
    {
        $employees = $this->filtered($request)->paginate(25)->withQueryString();

        return view('hrm::personel.index', [
            'employees' => $employees,
            'filters' => $this->filterValues($request),
            'departments' => $this->orgEnabled() ? HrmDepartment::tree() : collect(),
            'canContact' => $this->access->can('alan.iletisim'),
            'canCreate' => $this->access->can('personel.create') && $this->scope->seesAll(),
            'canExport' => $this->access->can('personel.export'),
            'ownId' => $this->scope->own()?->id,
        ]);
    }

    public function export(Request $request): Response
    {
        $this->allow($request, 'personel.export');

        $canContact = $this->access->can('alan.iletisim');
        $canId = $this->access->can('alan.kimlik');
        $rows = $this->filtered($request)->get();

        $head = ['Personel no', 'Ad', 'Soyad', 'Departman', 'Pozisyon', 'İş unvanı', 'Şube', 'Çalışma türü', 'İşe giriş', 'Durum'];
        if ($canContact) {
            array_push($head, 'Telefon', 'E-posta');
        }
        if ($canId) {
            $head[] = 'Kimlik no';
        }

        $this->audit->tenant('hrm.employee_exported', 'Personel listesi dışa aktarıldı ('.$rows->count().' kayıt).', null, ['kayit' => $rows->count(), 'iletisim' => $canContact, 'kimlik' => $canId]);

        return response()->streamDownload(function () use ($rows, $head, $canContact, $canId) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // Excel'de Türkçe karakterler doğru açılsın
            fputcsv($out, $head, ';', '"', '\\');

            foreach ($rows as $e) {
                $line = [
                    $e->employee_number, $e->first_name, $e->last_name, $e->department?->name, $e->position?->name, $e->jobTitle?->name, $e->branch?->name,
                    HrmEmployee::EMPLOYMENT_TYPES[$e->employment_type] ?? '', $e->hire_date?->format('d.m.Y'), $e->isActive() ? 'Aktif' : 'Ayrıldı',
                ];
                if ($canContact) {
                    array_push($line, $e->phone, $e->email);
                }
                if ($canId) {
                    $line[] = $e->national_id;
                }

                fputcsv($out, array_map([$this, 'csvSafe'], $line), ';', '"', '\\');
            }

            fclose($out);
        }, 'personel-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ── Oluşturma ──

    public function create(Request $request): View
    {
        $this->authorizeCreate($request);

        return view('hrm::personel.form', $this->formData(new HrmEmployee(['status' => HrmEmployee::STATUS_ACTIVE])));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeCreate($request);

        $data = $this->validated($request, null);
        unset($data['effective_date']);

        $employee = DB::transaction(function () use ($data, $request) {
            $data['employee_number'] = $this->settings->personnelNumberMode() === 'manual' ? $data['employee_number'] : EmployeeNumbers::next();
            $data['status'] = HrmEmployee::STATUS_ACTIVE;

            $employee = HrmEmployee::create($data);
            $this->savePhoto($request, $employee);

            $date = $employee->hire_date?->toDateString() ?? now()->toDateString();
            $this->history($employee, 'status', null, 'İşe girdi', $date, 'İşe giriş');
            foreach (self::TRACKED as $column => $field) {
                if ($employee->{$column} !== null) {
                    $this->history($employee, $field, null, $this->label($column, $employee->{$column}), $date, 'İlk atama');
                }
            }

            return $employee;
        });

        $this->audit->tenant('hrm.employee_changed', "“{$employee->fullName()}” personel kaydı oluşturuldu.", $employee, ['tur' => 'olusturma', 'personel_no' => $employee->employee_number]);

        return redirect()->route('hrm.personel.show', ['employee' => $employee->id])->with('status', 'Personel kaydı oluşturuldu.');
    }

    // ── Profil ──

    public function show(int $employee): View
    {
        $e = $this->scope->find($employee)->load(['department', 'position', 'jobTitle', 'branch', 'manager', 'membership.user']);

        return view('hrm::personel.show', [
            'e' => $e,
            'history' => $e->histories()->orderByDesc('effective_date')->orderByDesc('id')->get(),
            'canId' => $this->access->can('alan.kimlik'),
            'canContact' => $this->access->can('alan.iletisim'),
            'canEdit' => $this->access->can('personel.update'),
            'canManageJob' => $this->access->can('personel.update') && $this->scope->seesAll(),
            'orgEnabled' => $this->orgEnabled(),
            'documents' => $this->documentsFor($e),
            'docDownload' => $this->access->can('belge.view') ? 'hrm.belge.download' : 'hrm.self_servis.download',
            'canDocDelete' => $this->access->can('belge.delete') && $this->access->can('personel.update') && $this->access->can('belge.view'),
        ]);
    }

    public function photo(int $employee): Response
    {
        $e = $this->scope->find($employee);
        abort_unless($this->settings->featureEnabled('personel', 'fotograf') && $e->photo_file_id, 404);

        $file = StoredFile::findOrFail($e->photo_file_id);
        abort_unless(in_array($file->mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return Storage::disk($file->disk)->response($file->path, null, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'private, no-cache, must-revalidate', 'Vary' => 'Cookie',
        ]);
    }

    // ── Düzenleme ──

    public function edit(Request $request, int $employee): View
    {
        $this->allow($request, 'personel.update');

        return view('hrm::personel.form', $this->formData($this->scope->find($employee)));
    }

    public function update(Request $request, int $employee): RedirectResponse
    {
        $this->allow($request, 'personel.update');

        $e = $this->scope->find($employee);
        $before = $e->only(array_keys(self::FIELD_LABELS));

        $data = $this->validated($request, $e);
        $date = $data['effective_date'] ?? now()->toDateString();
        unset($data['effective_date']);

        // Belge alanları hatalıysa personel bilgisi de kaydedilmez
        if ($request->hasFile('doc_file')) {
            $this->allow($request, 'belge.create');
            $request->validate(['doc_name' => ['required', 'string', 'max:150'], 'doc_category' => ['required', 'string', 'max:100']], ['doc_name.required' => 'Belge adı gerekli.', 'doc_category.required' => 'Belge kategorisi gerekli.']);
        }

        DB::transaction(function () use ($e, $data, $request, $date) {
            $old = $e->only(array_keys(self::TRACKED));
            $e->update($data);
            $this->savePhoto($request, $e);

            foreach (self::TRACKED as $column => $field) {
                if (array_key_exists($column, $data) && ($old[$column] ?? null) != $e->{$column}) {
                    $this->history($e, $field, $this->label($column, $old[$column] ?? null), $this->label($column, $e->{$column}), $date);
                }
            }
        });

        $changed = [];
        foreach (self::FIELD_LABELS as $column => $label) {
            if (array_key_exists($column, $data) && (string) ($before[$column] ?? '') !== (string) ($e->{$column} ?? '')) {
                $changed[$label] = in_array($column, self::SENSITIVE, true) ? 'değişti' : ['onceki' => $this->display($column, $before[$column] ?? null), 'yeni' => $this->display($column, $e->{$column})];
            }
        }

        $this->audit->tenant('hrm.employee_changed', "“{$e->fullName()}” personel kaydı güncellendi.", $e, ['tur' => 'guncelleme', 'degisen_alanlar' => $changed]);

        $uploaded = $this->saveDocument($request, $e);

        return redirect()->route('hrm.personel.show', ['employee' => $e->id])->with('status', $uploaded ? 'Personel kaydı güncellendi, belge yüklendi.' : 'Personel kaydı güncellendi.');
    }

    // ── Durum: ayrılma, yeniden işe alma, arşiv ──

    public function leave(Request $request, int $employee): RedirectResponse
    {
        $e = $this->jobAction($request, $employee);

        if (! $e->isActive()) {
            throw ValidationException::withMessages(['employee' => 'Bu personel zaten ayrılmış görünüyor.']);
        }

        $data = $request->validate(['left_at' => ['required', 'date'], 'leave_reason' => ['nullable', 'string', 'max:255']]);

        DB::transaction(function () use ($e, $data) {
            $e->update(['status' => HrmEmployee::STATUS_LEFT, 'left_at' => $data['left_at'], 'leave_reason' => $data['leave_reason'] ?? null]);
            $this->history($e, 'status', 'Aktif', 'Ayrıldı', $data['left_at'], $data['leave_reason'] ?? null);
        });

        $this->audit->tenant('hrm.employee_changed', "“{$e->fullName()}” işten ayrıldı olarak işaretlendi.", $e, ['tur' => 'ayrilma', 'tarih' => $data['left_at'], 'neden' => $data['leave_reason'] ?? null]);

        return redirect()->route('hrm.personel.show', ['employee' => $e->id])->with('status', 'Personel ayrıldı olarak işaretlendi. Kaydı silinmedi; geçmişi korunuyor.');
    }

    public function rehire(Request $request, int $employee): RedirectResponse
    {
        $e = $this->jobAction($request, $employee);

        if ($e->isActive()) {
            throw ValidationException::withMessages(['employee' => 'Bu personel zaten aktif.']);
        }

        $data = $request->validate(['hire_date' => ['required', 'date']]);

        DB::transaction(function () use ($e, $data) {
            $e->update(['status' => HrmEmployee::STATUS_ACTIVE, 'hire_date' => $data['hire_date'], 'left_at' => null, 'leave_reason' => null, 'archived_at' => null]);
            $this->history($e, 'status', 'Ayrıldı', 'Aktif', $data['hire_date'], 'Yeniden işe alındı');
        });

        $this->audit->tenant('hrm.employee_changed', "“{$e->fullName()}” yeniden işe alındı.", $e, ['tur' => 'yeniden_ise_alma', 'tarih' => $data['hire_date']]);

        return redirect()->route('hrm.personel.show', ['employee' => $e->id])->with('status', 'Personel yeniden işe alındı.');
    }

    public function archive(Request $request, int $employee): RedirectResponse
    {
        $e = $this->jobAction($request, $employee);

        if ($e->isActive()) {
            throw ValidationException::withMessages(['employee' => 'Yalnızca işten ayrılmış personel arşivlenebilir. Önce ayrılış kaydı girin.']);
        }

        $e->update(['archived_at' => now()]);
        $this->audit->tenant('hrm.employee_changed', "“{$e->fullName()}” arşive alındı.", $e, ['tur' => 'arsivleme']);

        return redirect()->route('hrm.personel.index')->with('status', 'Personel arşive alındı.');
    }

    public function unarchive(Request $request, int $employee): RedirectResponse
    {
        $e = $this->jobAction($request, $employee);

        $e->update(['archived_at' => null]);
        $this->audit->tenant('hrm.employee_changed', "“{$e->fullName()}” arşivden çıkarıldı.", $e, ['tur' => 'arsivden_cikarma']);

        return redirect()->route('hrm.personel.show', ['employee' => $e->id])->with('status', 'Personel arşivden çıkarıldı.');
    }

    // ── Yardımcılar ──

    private function authorizeCreate(Request $request): void
    {
        $this->allow($request, 'personel.create');
        abort_unless($this->scope->seesAll(), 403, 'Personel eklemek için tüm personel kapsamında bir role sahip olmalısınız.');
    }

    /** Durum işlemleri: personel.update + tüm personel kapsamı; kayıt kapsam dışıysa 404. */
    private function jobAction(Request $request, int $id): HrmEmployee
    {
        $this->allow($request, 'personel.update');
        $employee = $this->scope->find($id);
        abort_unless($this->scope->seesAll(), 403, 'Bu işlem için tüm personel kapsamında bir role sahip olmalısınız.');

        return $employee;
    }

    private function orgEnabled(): bool
    {
        return $this->settings->moduleEnabled('organizasyon');
    }

    private function filterValues(Request $request): array
    {
        $status = (string) $request->query('durum', 'active');
        $sort = (string) $request->query('sirala', 'name');

        return [
            'q' => trim((string) $request->query('q', '')),
            'department' => (int) $request->query('departman', 0),
            'status' => in_array($status, ['active', 'left', 'all'], true) ? $status : 'active',
            'archived' => $request->boolean('arsiv'),
            'sort' => in_array($sort, ['name', 'number', 'hire'], true) ? $sort : 'name',
        ];
    }

    private function filtered(Request $request): Builder
    {
        $f = $this->filterValues($request);
        $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $canContact = $this->access->can('alan.iletisim');

        $query = $this->scope->query()->with(['department', 'position', 'jobTitle', 'branch']);

        $f['archived'] ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');

        if ($f['status'] !== 'all') {
            $query->where('status', $f['status']);
        }

        if ($f['department'] > 0) {
            $query->where('department_id', $f['department']);
        }

        if ($f['q'] !== '') {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']).'%';
            $query->where(function ($q) use ($term, $like, $canContact) {
                $q->where('first_name', $like, $term)->orWhere('last_name', $like, $term)->orWhere('employee_number', $like, $term)
                    ->orWhereRaw("(first_name || ' ' || last_name) {$like} ?", [$term]);
                if ($canContact) {
                    $q->orWhere('email', $like, $term);
                }
            });
        }

        match ($f['sort']) {
            'number' => $query->orderBy('employee_number'),
            'hire' => $query->orderByDesc('hire_date')->orderBy('last_name'),
            default => $query->orderBy('first_name')->orderBy('last_name'),
        };

        return $query;
    }

    private function formData(HrmEmployee $e): array
    {
        $org = $this->orgEnabled();
        $canJob = $this->scope->seesAll();
        $keep = fn ($model, $current) => $model::query()->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $current))->orderBy('name')->get();

        return [
            'e' => $e,
            'canId' => $this->access->can('alan.kimlik'),
            'canContact' => $this->access->can('alan.iletisim'),
            'canJob' => $canJob,
            'orgEnabled' => $org,
            'manualNumber' => $this->settings->personnelNumberMode() === 'manual',
            'photoEnabled' => $this->settings->featureEnabled('personel', 'fotograf'),
            'departments' => $org ? HrmDepartment::tree()->filter(fn ($d) => $d->is_active || $d->id === $e->department_id) : collect(),
            'positions' => $org ? $keep(HrmPosition::class, $e->position_id) : collect(),
            'titles' => $org ? $keep(HrmJobTitle::class, $e->job_title_id) : collect(),
            'branches' => $org && $this->settings->featureEnabled('organizasyon', 'sube') ? $keep(HrmBranch::class, $e->branch_id) : collect(),
            'managers' => $canJob ? HrmEmployee::where('status', HrmEmployee::STATUS_ACTIVE)->where('id', '!=', $e->id ?? 0)->orderBy('first_name')->get() : collect(),
            'memberships' => $canJob ? $this->linkableMemberships($e) : collect(),
            'documents' => $e->exists ? $this->documentsFor($e) : collect(),
            'canDocUpload' => $e->exists && $this->settings->moduleEnabled('belge') && $this->access->can('belge.create'),
            'canDocDelete' => $this->access->can('belge.delete'),
            'docCategories' => $this->settings->moduleEnabled('belge') ? HrmDocumentCategory::where('is_active', true)->orderBy('name')->pluck('name') : collect(),
        ];
    }

    /** Personelin güncel belgeleri: belge görme yetkisi (kapsam + hassas kural) ya da kişinin kendi belgeleri. */
    private function documentsFor(HrmEmployee $e)
    {
        if (! $this->settings->moduleEnabled('belge')) {
            return collect();
        }

        $own = $this->scope->own();
        if (! $this->access->can('belge.view') && ! ($own && $own->id === $e->id)) {
            return collect();
        }

        $query = HrmDocument::query()->with('category')->where('employee_id', $e->id)->where('is_current', true);

        if (! $this->access->can('alan.hassas_belge')) {
            $query->whereNotIn('category_id', HrmDocumentCategory::where('is_sensitive', true)->select('id'));
        }

        return $query->orderByDesc('id')->get();
    }

    /** İş Bilgileri altındaki yükleme alanı: Ad, Kategori (serbest metin) ve dosya. Kategori yoksa oluşturulur. */
    private function saveDocument(Request $request, HrmEmployee $e): bool
    {
        if (! $request->hasFile('doc_file')) {
            return false;
        }

        $this->allow($request, 'belge.create');
        abort_unless($this->settings->moduleEnabled('belge'), 404);

        $data = $request->validate([
            'doc_name' => ['required', 'string', 'max:150'],
            'doc_category' => ['required', 'string', 'max:100'],
            'doc_file' => ['required', 'file'],
        ], ['doc_name.required' => 'Belge adı gerekli.', 'doc_category.required' => 'Belge kategorisi gerekli.', 'doc_file.required' => 'Bir dosya seçin.']);

        $name = trim($data['doc_category']);
        $category = HrmDocumentCategory::whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($category && $category->is_sensitive && ! $this->access->can('alan.hassas_belge')) {
            throw ValidationException::withMessages(['doc_category' => 'Bu kategoriye belge yükleme yetkiniz yok.']);
        }

        $category ??= HrmDocumentCategory::create(['name' => $name, 'is_sensitive' => false, 'is_active' => true]);

        $stored = $this->files->store($request->file('doc_file'), $e);
        $doc = HrmDocument::create([
            'employee_id' => $e->id, 'category_id' => $category->id, 'title' => trim($data['doc_name']),
            'file_id' => $stored->id, 'uploaded_by_user_id' => $request->user('web')->id,
        ]);

        $this->audit->tenant('hrm.document_changed', "{$e->fullName()} için “{$doc->title}” belgesi yüklendi ({$category->name}).", $doc, ['tur' => 'belge', 'islem' => 'yüklendi']);

        return true;
    }

    public function destroyDocument(Request $request, int $employee, int $document): RedirectResponse
    {
        $this->allow($request, 'personel.update');
        $this->allow($request, 'belge.delete');

        $e = $this->scope->find($employee);
        $doc = HrmDocument::where('employee_id', $e->id)->findOrFail($document);

        if ($doc->category?->is_sensitive && ! $this->access->can('alan.hassas_belge')) {
            abort(404);
        }

        DB::transaction(function () use ($doc) {
            if ($doc->is_current && $doc->replaces_id) {
                HrmDocument::whereKey($doc->replaces_id)->update(['is_current' => true]);
            }
            HrmDocument::where('replaces_id', $doc->id)->update(['replaces_id' => $doc->replaces_id]);
            $doc->delete();
        });

        if ($doc->file_id && ($file = StoredFile::find($doc->file_id))) {
            $this->files->delete($file);
        }

        $this->audit->tenant('hrm.document_changed', "{$e->fullName()} için “{$doc->title}” belgesi silindi.", null, ['tur' => 'belge', 'islem' => 'silindi']);

        return redirect()->route('hrm.personel.edit', ['employee' => $e->id])->with('status', 'Belge silindi.');
    }

    /** Hesap bağlanabilecek kullanıcılar: aktif, İK ürününe erişimi olan, başka personele bağlı olmayan. */
    private function linkableMemberships(HrmEmployee $e)
    {
        $taken = HrmEmployee::whereNotNull('membership_id')->where('id', '!=', $e->id ?? 0)->pluck('membership_id');

        return Membership::with('user:id,name,email')
            ->where('status', Membership::STATUS_ACTIVE)
            ->whereIn('id', ProductAccess::where('product_key', 'hrm')->select('membership_id'))
            ->whereNotIn('id', $taken)
            ->orderBy('id')
            ->get();
    }

    private function validated(Request $request, ?HrmEmployee $e): array
    {
        $orgId = $this->current->id();
        $canJob = $this->scope->seesAll();
        $exists = fn (string $table) => Rule::exists($table, 'id')->where('organization_id', $orgId);

        $rules = [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', Rule::in(array_keys(HrmEmployee::GENDERS))],
            'nationality' => ['nullable', 'string', 'max:60'],
            'marital_status' => ['nullable', Rule::in(array_keys(HrmEmployee::MARITAL))],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
            'effective_date' => ['nullable', 'date'],
        ];

        if ($this->access->can('alan.iletisim')) {
            $rules += [
                'phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'email', 'max:191'], 'address' => ['nullable', 'string', 'max:500'],
                'emergency_name' => ['nullable', 'string', 'max:120'], 'emergency_phone' => ['nullable', 'string', 'max:30'],
            ];
        }

        if ($this->access->can('alan.kimlik')) {
            $rules['national_id'] = ['nullable', 'string', 'max:30'];
        }

        if ($canJob) {
            $rules += [
                'hire_date' => ['nullable', 'date'],
                'employment_type' => ['nullable', Rule::in(array_keys(HrmEmployee::EMPLOYMENT_TYPES))],
                'probation_end_date' => ['nullable', 'date'],
                'contract_end_date' => ['nullable', 'date'],
                'manager_id' => ['nullable', 'integer', $exists('hrm_employees')],
                'membership_id' => ['nullable', 'integer', $exists('memberships'), Rule::unique('hrm_employees', 'membership_id')->where('organization_id', $orgId)->ignore($e?->id)],
            ];

            if ($this->orgEnabled()) {
                $rules += [
                    'department_id' => ['nullable', 'integer', $exists('hrm_departments')],
                    'position_id' => ['nullable', 'integer', $exists('hrm_positions')],
                    'job_title_id' => ['nullable', 'integer', $exists('hrm_job_titles')],
                    'branch_id' => ['nullable', 'integer', $exists('hrm_branches')],
                ];
            }

            if ($this->settings->personnelNumberMode() === 'manual') {
                $rules['employee_number'] = ['required', 'string', 'max:30', Rule::unique('hrm_employees', 'employee_number')->where('organization_id', $orgId)->ignore($e?->id)];
            }
        }

        $data = $request->validate($rules, ['membership_id.unique' => 'Bu kullanıcı başka bir personel kaydına bağlı.', 'employee_number.unique' => 'Bu personel numarası kullanılıyor.']);

        if (! empty($data['manager_id'])) {
            $this->assertManagerValid((int) $data['manager_id'], $e);
        }

        if (! empty($data['membership_id'])) {
            $ok = Membership::where('status', Membership::STATUS_ACTIVE)->whereKey($data['membership_id'])
                ->whereIn('id', ProductAccess::where('product_key', 'hrm')->select('membership_id'))->exists();

            if (! $ok) {
                throw ValidationException::withMessages(['membership_id' => 'Yalnızca İK ürününe erişimi olan aktif kullanıcılar bağlanabilir.']);
            }
        }

        unset($data['photo'], $data['remove_photo']);

        return $data;
    }

    /** Yönetici kişinin kendisi ya da kendi astlarından biri olamaz (döngü). */
    private function assertManagerValid(int $managerId, ?HrmEmployee $e): void
    {
        if ($e === null) {
            return;
        }

        $seen = [];
        $cursor = $managerId;

        while ($cursor !== null && ! in_array($cursor, $seen, true)) {
            if ($cursor === $e->id) {
                throw ValidationException::withMessages(['manager_id' => 'Bir personel kendisinin ya da kendi astlarından birinin astı olamaz.']);
            }

            $seen[] = $cursor;
            $cursor = HrmEmployee::whereKey($cursor)->value('manager_id');
        }
    }

    private function savePhoto(Request $request, HrmEmployee $e): void
    {
        if (! $this->settings->featureEnabled('personel', 'fotograf')) {
            return;
        }

        $remove = $request->boolean('remove_photo');
        $upload = $request->file('photo');

        if (($remove || $upload) && $e->photo_file_id) {
            if ($old = StoredFile::find($e->photo_file_id)) {
                $this->files->delete($old);
            }
            $e->update(['photo_file_id' => null]);
        }

        if ($upload) {
            $stored = $this->files->store($upload, $e);
            $e->update(['photo_file_id' => $stored->id]);
        }
    }

    private function history(HrmEmployee $e, string $field, ?string $from, ?string $to, string $date, ?string $note = null): void
    {
        HrmEmployeeHistory::create([
            'employee_id' => $e->id, 'field' => $field, 'from_label' => $from, 'to_label' => $to,
            'effective_date' => $date, 'note' => $note, 'changed_by_user_id' => auth('web')->id(),
        ]);
    }

    /** Geçmişte ve kayıtta gösterilecek ad. */
    private function label(string $column, mixed $id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }

        return match ($column) {
            'department_id' => HrmDepartment::find($id)?->name,
            'position_id' => HrmPosition::find($id)?->name,
            'job_title_id' => HrmJobTitle::find($id)?->name,
            'branch_id' => HrmBranch::find($id)?->name,
            'manager_id' => HrmEmployee::find($id)?->fullName(),
            'employment_type' => HrmEmployee::EMPLOYMENT_TYPES[$id] ?? $id,
            default => (string) $id,
        };
    }

    private function display(string $column, mixed $value): ?string
    {
        if (isset(self::TRACKED[$column])) {
            return $this->label($column, $value);
        }

        return $value instanceof \DateTimeInterface ? $value->format('d.m.Y') : ($value === null ? null : (string) $value);
    }

    /** Excel'de formül olarak çalışabilecek hücreleri etkisizleştirir (=, +, -, @). */
    private function csvSafe(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
