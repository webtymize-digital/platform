<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Files\FileStorage;
use App\Core\Files\Models\StoredFile;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmDocument;
use Modules\Hrm\Models\HrmDocumentAccess;
use Modules\Hrm\Models\HrmDocumentCategory;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modül 7: personel belgeleri. Rota: /ik/belge
 *
 * Güvenlik kuralları:
 *  - Belgeler rolün kapsamına göre görünür; kapsam dışı belge 404 verir.
 *  - "Hassas" kategorideki belgeleri yalnızca "hassas belge" yetkisi olanlar görür, indirir, yükler; yetkisiz için belge yok sayılır (404).
 *  - Dosyalar özel diskte durur; yalnızca bu kontrollerden geçen indirme adresiyle verilir.
 *  - Yükleme, yeni sürüm, indirme ve silme kayda geçer (erişim geçmişi özelliği açıksa).
 */
class DocumentController
{
    use AuthorizesHrm;

    public function __construct(
        private CurrentOrganization $current,
        private HrmAccess $access,
        private EmployeeAccess $scope,
        private HrmSettings $settings,
        private AuditLogger $audit,
        private FileStorage $files,
    ) {}

    public function index(Request $request): View
    {
        $f = [
            'q' => trim((string) $request->query('q', '')),
            'category' => (int) $request->query('kategori', 0),
            'employee' => (int) $request->query('personel', 0),
            'validity' => in_array($request->query('durum'), ['expiring', 'expired'], true) ? (string) $request->query('durum') : 'all',
            'history' => $request->boolean('gecmis'),
        ];

        $query = $this->documents()->with(['employee', 'category']);

        if (! $f['history']) {
            $query->where('is_current', true);
        }

        if ($f['category'] > 0) {
            $query->where('category_id', $f['category']);
        }

        if ($f['employee'] > 0) {
            $query->where('employee_id', $f['employee']);
        }

        $validity = $this->validityOn();
        if ($validity && $f['validity'] === 'expired') {
            $query->where('is_current', true)->whereNotNull('expires_at')->whereDate('expires_at', '<', today()->toDateString());
        } elseif ($validity && $f['validity'] === 'expiring') {
            $query->where('is_current', true)->where(function ($q) {
                $q->whereBetween('expires_at', [today()->toDateString(), today()->addDays(30)->toDateString()])
                    ->orWhere(fn ($r) => $r->whereNotNull('renew_at')->whereDate('renew_at', '<=', today()->toDateString())->where(fn ($e) => $e->whereNull('expires_at')->orWhereDate('expires_at', '>=', today()->toDateString())));
            });
        }

        if ($f['q'] !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']).'%';
            $query->where(function ($q) use ($like, $pattern) {
                $q->where('title', $like, $pattern)->orWhereHas('employee', fn ($e) => $e->where('first_name', $like, $pattern)->orWhere('last_name', $like, $pattern)->orWhere('employee_number', $like, $pattern)
                    ->orWhereRaw("(first_name || ' ' || last_name) {$like} ?", [$pattern]));
            });
        }

        $query->orderByRaw('expires_at is null')->orderBy('expires_at')->orderByDesc('id');

        $counts = null;
        if ($validity) {
            $base = fn () => $this->documents()->where('is_current', true);
            $counts = [
                'expired' => $base()->whereNotNull('expires_at')->whereDate('expires_at', '<', today()->toDateString())->count(),
                'expiring' => $base()->whereBetween('expires_at', [today()->toDateString(), today()->addDays(30)->toDateString()])->count(),
            ];
        }

        return view('hrm::belge.index', [
            'documents' => $query->paginate(25)->withQueryString(),
            'filters' => $f,
            'categories' => $this->visibleCategories(false),
            'counts' => $counts,
            'validityOn' => $validity,
            'canCreate' => $this->access->can('belge.create'),
            'canManage' => $this->access->can('belge.update'),
            'accessLogOn' => $this->accessLogOn() && $this->access->can('denetim.view'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->allow($request, 'belge.create');

        return view('hrm::belge.create', [
            'employees' => $this->scope->query()->orderBy('first_name')->orderBy('last_name')->limit(1000)->get(),
            'categories' => $this->visibleCategories(true),
            'bulk' => $this->settings->featureEnabled('belge', 'toplu_yukleme'),
            'validityOn' => $this->validityOn(),
            'selected' => (int) $request->query('personel', 0),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request, 'belge.create');

        $bulk = $this->settings->featureEnabled('belge', 'toplu_yukleme');

        $rules = [
            'employee_id' => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
            'title' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
        ] + $this->dateRules($request);

        $rules += $bulk
            ? ['files' => ['required', 'array', 'min:1', 'max:20'], 'files.*' => ['file']]
            : ['file' => ['required', 'file']];

        $data = $request->validate($rules, ['file.required' => 'Bir dosya seçin.', 'files.required' => 'En az bir dosya seçin.', 'employee_id.required' => 'Personel seçin.', 'category_id.required' => 'Kategori seçin.']);

        $employee = $this->scope->query()->find((int) $data['employee_id']);
        if (! $employee) {
            throw ValidationException::withMessages(['employee_id' => 'Bu personel için belge yükleyemezsiniz.']);
        }

        $category = $this->visibleCategories(true)->firstWhere('id', (int) $data['category_id']);
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'Geçerli bir kategori seçin.']);
        }

        /** @var array<int,UploadedFile> $uploads */
        $uploads = $bulk ? array_values($request->file('files', [])) : [$request->file('file')];

        if (! $bulk && ($data['title'] ?? '') === '') {
            throw ValidationException::withMessages(['title' => 'Belge başlığı gerekli.']);
        }

        $created = 0;
        foreach ($uploads as $upload) {
            $title = (! $bulk || count($uploads) === 1) && ($data['title'] ?? '') !== ''
                ? trim($data['title'])
                : mb_substr(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME) ?: 'Belge', 0, 150);

            $stored = $this->files->store($upload, $employee);
            $doc = HrmDocument::create([
                'employee_id' => $employee->id, 'category_id' => $category->id, 'title' => $title, 'description' => $data['description'] ?? null,
                'file_id' => $stored->id, 'uploaded_by_user_id' => $request->user('web')->id,
            ] + $this->dates($data));

            $this->record($doc, 'upload');
            $this->log("{$employee->fullName()} için “{$title}” belgesi yüklendi ({$category->name}).", $doc, 'yüklendi');
            $created++;
        }

        return redirect()->route('hrm.belge.index', ['personel' => $employee->id])->with('status', $created === 1 ? 'Belge yüklendi.' : "{$created} belge yüklendi.");
    }

    public function show(int $id): View
    {
        $doc = $this->documents()->with(['employee', 'category', 'file'])->findOrFail($id);

        $versions = collect([$doc]);
        $cursor = $doc;
        for ($i = 0; $i < 50 && $cursor->replaces_id; $i++) {
            $cursor = $this->documents()->with('file')->find($cursor->replaces_id);
            if (! $cursor) {
                break;
            }
            $versions->push($cursor);
        }

        return view('hrm::belge.show', [
            'doc' => $doc,
            'versions' => $versions,
            'validityOn' => $this->validityOn(),
            'canUpdate' => $this->access->can('belge.update'),
            'canDelete' => $this->access->can('belge.delete'),
            'accesses' => $this->accessLogOn() && $this->access->can('denetim.view')
                ? HrmDocumentAccess::where('document_id', $doc->id)->orderByDesc('id')->limit(50)->get() : collect(),
            'users' => User::whereIn('id', HrmDocumentAccess::where('document_id', $doc->id)->whereNotNull('user_id')->select('user_id'))->pluck('name', 'id'),
        ]);
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        $this->allow($request, 'belge.view');
        $doc = $this->documents()->with('employee')->findOrFail($id);
        $file = $doc->file_id ? StoredFile::find($doc->file_id) : null;
        abort_unless($file, 404, 'Dosya bulunamadı.');

        $this->record($doc, 'download');

        return $this->files->download($file);
    }

    public function edit(Request $request, int $id): View
    {
        $this->allow($request, 'belge.update');

        return view('hrm::belge.edit', [
            'doc' => $this->documents()->with(['employee', 'category'])->findOrFail($id),
            'categories' => $this->visibleCategories(true),
            'validityOn' => $this->validityOn(),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'belge.update');
        $doc = $this->documents()->with(['employee', 'category'])->findOrFail($id);

        $data = $request->validate([
            'category_id' => ['required', 'integer'], 'title' => ['required', 'string', 'max:150'], 'description' => ['nullable', 'string', 'max:500'],
        ] + $this->dateRules($request), ['title.required' => 'Belge başlığı gerekli.']);

        $category = $this->visibleCategories(true)->firstWhere('id', (int) $data['category_id']) ?? ($doc->category_id === (int) $data['category_id'] ? $doc->category : null);
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'Geçerli bir kategori seçin.']);
        }

        $doc->update(['category_id' => $category->id, 'title' => trim($data['title']), 'description' => $data['description'] ?? null] + $this->dates($data, $doc));
        $this->log("{$doc->employee->fullName()} için “{$doc->title}” belge bilgileri güncellendi.", $doc, 'güncellendi');

        return redirect()->route('hrm.belge.show', ['id' => $doc->id])->with('status', 'Belge bilgileri güncellendi.');
    }

    /** Aynı belgenin yeni sürümünü yükler; eski sürüm geçmişte kalır. */
    public function newVersion(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'belge.update');
        $old = $this->documents()->with(['employee'])->findOrFail($id);

        if (! $old->is_current) {
            throw ValidationException::withMessages(['file' => 'Yalnızca güncel sürüm için yeni sürüm yüklenebilir.']);
        }

        $data = $request->validate(['file' => ['required', 'file']] + $this->dateRules($request), ['file.required' => 'Bir dosya seçin.']);

        $stored = $this->files->store($request->file('file'), $old->employee);

        $new = DB::transaction(function () use ($old, $stored, $data, $request) {
            $old->update(['is_current' => false]);

            return HrmDocument::create([
                'employee_id' => $old->employee_id, 'category_id' => $old->category_id, 'title' => $old->title, 'description' => $old->description,
                'file_id' => $stored->id, 'replaces_id' => $old->id, 'uploaded_by_user_id' => $request->user('web')->id,
            ] + $this->dates($data));
        });

        $this->record($new, 'version');
        $this->log("{$old->employee->fullName()} için “{$old->title}” belgesinin yeni sürümü yüklendi.", $new, 'yeni sürüm');

        return redirect()->route('hrm.belge.show', ['id' => $new->id])->with('status', 'Yeni sürüm yüklendi.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'belge.delete');
        $doc = $this->documents()->with('employee')->findOrFail($id);

        DB::transaction(function () use ($doc) {
            // Zincir bozulmasın: bu sürümü silince bir önceki sürüm güncel olur / sonraki sürüm bir öncekine bağlanır
            if ($doc->is_current && $doc->replaces_id) {
                HrmDocument::whereKey($doc->replaces_id)->update(['is_current' => true]);
            }
            HrmDocument::where('replaces_id', $doc->id)->update(['replaces_id' => $doc->replaces_id]);
            $doc->delete();
        });

        if ($doc->file_id && ($file = StoredFile::find($doc->file_id))) {
            $this->files->delete($file);
        }

        $this->record($doc, 'delete');
        $this->log("{$doc->employee->fullName()} için “{$doc->title}” belgesi silindi.", null, 'silindi');

        return redirect()->route('hrm.belge.index', ['personel' => $doc->employee_id])->with('status', 'Belge silindi.');
    }

    public function accessLog(Request $request): View
    {
        abort_unless($this->accessLogOn(), 404);
        $this->allow($request, 'denetim.view');

        $rows = HrmDocumentAccess::whereIn('employee_id', $this->scope->query()->select('id'))->orderByDesc('id')->paginate(40);

        return view('hrm::belge.access-log', [
            'rows' => $rows,
            'users' => User::whereIn('id', collect($rows->items())->pluck('user_id')->filter()->unique())->pluck('name', 'id'),
        ]);
    }

    // ── Yardımcılar ──

    /** Kapsamdaki personelin, görülmesine izin verilen kategorideki belgeleri. */
    private function documents(): Builder
    {
        $query = HrmDocument::query()->whereIn('employee_id', $this->scope->query()->select('id'));

        if (! $this->access->can('alan.hassas_belge')) {
            $query->whereNotIn('category_id', HrmDocumentCategory::where('is_sensitive', true)->select('id'));
        }

        return $query;
    }

    /** Kullanıcının görebileceği kategoriler (hassaslar yalnızca yetkiliye); $activeOnly pasifleri eler. */
    private function visibleCategories(bool $activeOnly)
    {
        return HrmDocumentCategory::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->when(! $this->access->can('alan.hassas_belge'), fn ($q) => $q->where('is_sensitive', false))
            ->orderBy('name')->get();
    }

    private function validityOn(): bool
    {
        return $this->settings->featureEnabled('belge', 'gecerlilik');
    }

    private function accessLogOn(): bool
    {
        return $this->settings->featureEnabled('belge', 'erisim_gecmisi');
    }

    private function dateRules(Request $request): array
    {
        if (! $this->validityOn()) {
            return [];
        }

        // Bitiş, yalnızca veriş tarihi de girildiyse ondan önce olamaz
        $expires = ['nullable', 'date'];
        if ($request->filled('issued_at')) {
            $expires[] = 'after_or_equal:issued_at';
        }

        return ['issued_at' => ['nullable', 'date'], 'expires_at' => $expires, 'renew_at' => ['nullable', 'date']];
    }

    /** Geçerlilik özelliği kapalıysa tarihler dokunulmadan kalır. */
    private function dates(array $data, ?HrmDocument $keep = null): array
    {
        if (! $this->validityOn()) {
            return $keep ? [] : ['issued_at' => null, 'expires_at' => null, 'renew_at' => null];
        }

        return ['issued_at' => $data['issued_at'] ?? null, 'expires_at' => $data['expires_at'] ?? null, 'renew_at' => $data['renew_at'] ?? null];
    }

    private function record(HrmDocument $doc, string $action): void
    {
        if (! $this->accessLogOn()) {
            return;
        }

        $employee = $doc->employee ?? HrmEmployee::find($doc->employee_id);

        HrmDocumentAccess::create([
            'document_id' => $action === 'delete' ? null : $doc->id, 'employee_id' => $doc->employee_id,
            'document_title' => $doc->title, 'employee_name' => $employee?->fullName(),
            'action' => $action, 'user_id' => auth('web')->id(),
        ]);
    }

    private function log(string $description, ?HrmDocument $subject, string $what): void
    {
        $this->audit->tenant('hrm.document_changed', $description, $subject, ['tur' => 'belge', 'islem' => $what]);
    }
}
