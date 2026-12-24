<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Files\FileStorage;
use App\Core\Files\Models\StoredFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmApplication;
use Modules\Hrm\Models\HrmApplicationEvent;
use Modules\Hrm\Models\HrmCandidate;
use Modules\Hrm\Models\HrmCandidateFile;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmJobPosting;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modül 5.2 ve 5.4: adaylar, aday havuzu, aday dosyaları, saklama ve silme. Rota: /ik/ise-alim/adaylar
 *
 *  - Aday verisi kişisel veridir: kayıt oluşunca saklama süresi (ayarlardaki ay sayısı) başlar; süre dolunca "Saklama" ekranında
 *    anonimleştirilir (ad, iletişim, not, dosya silinir; başvuru istatistikleri kalır) ya da tamamen silinir.
 *  - Dosyalar özel diskte durur, Core'un genel adresinden verilmez; yalnızca bu rotalarla indirilir.
 *  - Personele dönüştürülen adayın kaydı silinmez (anonimleştirilebilir), personel kaydı bundan etkilenmez.
 */
class CandidateController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private HrmSettings $settings, private AuditLogger $audit, private FileStorage $files) {}

    public function index(Request $request): View
    {
        $this->allow($request, 'ise_alim.view');
        $pool = $this->poolOn();

        $f = [
            'q' => trim((string) $request->query('q', '')),
            'tag' => $pool ? trim((string) $request->query('etiket', '')) : '',
            'source' => trim((string) $request->query('kaynak', '')),
            'posting' => (int) $request->query('ilan', 0),
            'pool' => $pool && $request->boolean('havuz'),
        ];

        $query = HrmCandidate::query()->withCount(['applications as open_apps' => fn ($q) => $q->where('outcome', 'open')])->whereNull('anonymized_at');

        if ($f['q'] !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $p = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']).'%';
            $query->where(fn ($q) => $q->where('first_name', $like, $p)->orWhere('last_name', $like, $p)->orWhere('email', $like, $p)->orWhere('skills', $like, $p)
                ->orWhereRaw("(first_name || ' ' || last_name) {$like} ?", [$p]));
        }
        if ($f['tag'] !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where('tags', $like, '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['tag']).'%');
        }
        if ($f['source'] !== '') {
            $query->where('source', $f['source']);
        }
        if ($f['posting'] > 0) {
            $query->whereHas('applications', fn ($q) => $q->where('posting_id', $f['posting']));
        }
        if ($f['pool']) {   // havuzda: açık başvurusu olmayan ve işe alınmamış adaylar
            $query->whereNull('employee_id')->whereDoesntHave('applications', fn ($q) => $q->where('outcome', 'open'));
        }

        return view('hrm::ise_alim.candidates', [
            'candidates' => $query->orderBy('last_name')->orderBy('first_name')->paginate(25)->withQueryString(),
            'filters' => $f,
            'poolOn' => $pool,
            'sources' => HrmCandidate::whereNotNull('source')->where('source', '!=', '')->distinct()->orderBy('source')->pluck('source'),
            'postings' => HrmJobPosting::orderByDesc('id')->limit(200)->get(['id', 'title']),
            'canCreate' => $this->access->can('ise_alim.create'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->allow($request, 'ise_alim.create');

        return view('hrm::ise_alim.candidate-form', ['candidate' => null, 'postings' => $this->openPostings(), 'poolOn' => $this->poolOn()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request, 'ise_alim.create');
        $data = $this->validated($request);

        $posting = null;
        if ($request->filled('posting_id')) {
            $posting = HrmJobPosting::find((int) $request->input('posting_id'));
            if (! $posting) {
                throw ValidationException::withMessages(['posting_id' => 'Geçerli bir ilan seçin.']);
            }
        }

        $request->validate(['resume' => ['nullable', 'file']]);

        $candidate = DB::transaction(function () use ($data, $request, $posting) {
            $candidate = HrmCandidate::create($data + [
                'retention_until' => today()->addMonths($this->retentionMonths())->toDateString(),
                'created_by_user_id' => $request->user('web')->id,
            ]);

            if ($posting) {
                $this->apply($candidate, $posting->id, $request->input('applied_at'));
            } else {
                $this->apply($candidate, null, $request->input('applied_at'));
            }

            if ($request->hasFile('resume')) {
                $this->attach($candidate, $request->file('resume'), 'Özgeçmiş', true);
            }

            return $candidate;
        });

        $this->audit->tenant('hrm.employee_changed', "“{$candidate->fullName()}” adayı kaydedildi.", $candidate, ['tur' => 'aday']);

        return redirect()->route('hrm.ise_alim.candidates.show', ['id' => $candidate->id])->with('status', 'Aday kaydedildi.');
    }

    public function show(Request $request, int $id): View
    {
        $this->allow($request, 'ise_alim.view');
        $candidate = HrmCandidate::with(['files', 'employee'])->findOrFail($id);
        $canMoney = $this->access->can('alan.ucret');

        $applications = $candidate->applications()->with(['posting', 'events', 'interviews.interviewer'])->orderByDesc('id')->get();

        return view('hrm::ise_alim.candidate-show', [
            'candidate' => $candidate,
            'applications' => $applications,
            'postings' => HrmJobPosting::whereIn('status', ['open', 'paused'])->orderBy('title')->get(['id', 'title']),
            'interviewers' => HrmEmployee::where('status', 'active')->orderBy('first_name')->orderBy('last_name')->limit(500)->get(),
            'canCreate' => $this->access->can('ise_alim.create'),
            'canUpdate' => $this->access->can('ise_alim.update'),
            'canDelete' => $this->access->can('ise_alim.delete'),
            'canMoney' => $canMoney,
            'canHire' => $this->settings->featureEnabled('ise_alim', 'personele_donustur') && $this->access->can('ise_alim.update') && $this->access->can('personel.create') && $this->access->scope() === 'all',
            'interviewOn' => $this->settings->featureEnabled('ise_alim', 'gorusme'),
            'poolOn' => $this->poolOn(),
            'manualNumber' => $this->settings->personnelNumberMode() === 'manual',
        ]);
    }

    public function edit(Request $request, int $id): View
    {
        $this->allow($request, 'ise_alim.update');

        return view('hrm::ise_alim.candidate-form', ['candidate' => HrmCandidate::whereNull('anonymized_at')->findOrFail($id), 'postings' => collect(), 'poolOn' => $this->poolOn()]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        $candidate = HrmCandidate::whereNull('anonymized_at')->findOrFail($id);
        $candidate->update($this->validated($request));
        $this->audit->tenant('hrm.employee_changed', "“{$candidate->fullName()}” aday bilgileri güncellendi.", $candidate, ['tur' => 'aday']);

        return redirect()->route('hrm.ise_alim.candidates.show', ['id' => $candidate->id])->with('status', 'Aday bilgileri güncellendi.');
    }

    // ── Dosyalar ──

    public function upload(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        $candidate = HrmCandidate::whereNull('anonymized_at')->findOrFail($id);
        $data = $request->validate(['file' => ['required', 'file'], 'title' => ['nullable', 'string', 'max:150'], 'is_resume' => ['nullable', 'boolean']], ['file.required' => 'Bir dosya seçin.']);

        $upload = $request->file('file');
        $title = trim((string) ($data['title'] ?? '')) ?: mb_substr(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME) ?: 'Belge', 0, 150);
        $this->attach($candidate, $upload, $title, $request->boolean('is_resume'));
        $this->audit->tenant('hrm.employee_changed', "“{$candidate->fullName()}” adayına dosya eklendi.", $candidate, ['tur' => 'aday_dosyasi']);

        return back()->with('status', 'Dosya eklendi.');
    }

    public function download(Request $request, int $id, int $fileId): StreamedResponse
    {
        $this->allow($request, 'ise_alim.view');
        $row = HrmCandidateFile::where('candidate_id', HrmCandidate::findOrFail($id)->id)->findOrFail($fileId);
        $file = StoredFile::findOrFail($row->file_id);

        return $this->files->download($file);
    }

    public function deleteFile(Request $request, int $id, int $fileId): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        $candidate = HrmCandidate::findOrFail($id);
        $row = HrmCandidateFile::where('candidate_id', $candidate->id)->findOrFail($fileId);

        if ($file = StoredFile::find($row->file_id)) {
            $this->files->delete($file);
        }
        $row->delete();
        $this->audit->tenant('hrm.employee_changed', "“{$candidate->fullName()}” adayının dosyası silindi.", $candidate, ['tur' => 'aday_dosyasi']);

        return back()->with('status', 'Dosya silindi.');
    }

    // ── Aday havuzu: başka pozisyona yönlendirme ──

    public function redirectToPosting(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        abort_unless($this->poolOn(), 404);
        $candidate = HrmCandidate::whereNull('anonymized_at')->findOrFail($id);
        $postingId = (int) $request->validate(['posting_id' => ['required', 'integer']], ['posting_id.required' => 'İlan seçin.'])['posting_id'];

        $posting = HrmJobPosting::whereIn('status', ['open', 'paused'])->find($postingId);
        if (! $posting) {
            throw ValidationException::withMessages(['posting_id' => 'Geçerli ve açık bir ilan seçin.']);
        }
        if ($candidate->applications()->where('posting_id', $posting->id)->where('outcome', 'open')->exists()) {
            throw ValidationException::withMessages(['posting_id' => 'Aday bu ilana zaten başvurmuş, süreci devam ediyor.']);
        }

        $this->apply($candidate, $posting->id, null, 'Aday havuzundan yönlendirildi');
        $this->audit->tenant('hrm.employee_changed', "“{$candidate->fullName()}” adayı “{$posting->title}” ilanına yönlendirildi.", $candidate, ['tur' => 'aday']);

        return back()->with('status', 'Aday ilana yönlendirildi; başvurusu ayrı takip edilir.');
    }

    // ── Saklama ve silme ──

    public function retention(Request $request): View
    {
        $this->allow($request, 'ise_alim.delete');

        return view('hrm::ise_alim.retention', [
            'due' => HrmCandidate::whereNull('anonymized_at')->whereNotNull('retention_until')->whereDate('retention_until', '<=', today()->toDateString())
                ->whereDoesntHave('applications', fn ($q) => $q->where('outcome', 'open'))->orderBy('retention_until')->limit(300)->get(),
            'months' => $this->retentionMonths(),
            'anonymized' => HrmCandidate::whereNotNull('anonymized_at')->count(),
        ]);
    }

    public function setRetention(Request $request): RedirectResponse
    {
        $this->allow($request, 'ayarlar.manage');
        $months = (int) $request->validate(['months' => ['required', 'integer', 'between:1,120']], ['months.required' => 'Saklama süresini ay olarak girin.'])['months'];
        $this->settings->row()->update(['candidate_retention_months' => $months]);
        $this->audit->tenant('hrm.employee_changed', "Aday saklama süresi {$months} ay olarak ayarlandı.", null, ['tur' => 'aday_saklama']);

        return back()->with('status', 'Saklama süresi güncellendi. Yalnızca bundan sonra eklenen adaylar için geçerlidir.');
    }

    public function extend(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        $candidate = HrmCandidate::whereNull('anonymized_at')->findOrFail($id);
        $candidate->update(['retention_until' => today()->addMonths(12)->toDateString()]);
        $this->audit->tenant('hrm.employee_changed', "“{$candidate->fullName()}” adayının saklama süresi 12 ay uzatıldı.", $candidate, ['tur' => 'aday_saklama']);

        return back()->with('status', 'Saklama süresi 12 ay uzatıldı.');
    }

    /** Kişisel veriyi siler, başvuru istatistiklerini (aşama, sonuç, kaynak) bırakır. */
    public function anonymize(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.delete');
        $candidate = HrmCandidate::whereNull('anonymized_at')->findOrFail($id);

        if ($candidate->applications()->where('outcome', 'open')->exists()) {
            throw ValidationException::withMessages(['candidate' => 'Süreci devam eden adayın verisi silinemez. Önce başvuruyu sonuçlandırın.']);
        }

        $this->wipe($candidate);
        $this->audit->tenant('hrm.employee_changed', 'Bir adayın kişisel verisi anonimleştirildi.', null, ['tur' => 'aday_saklama', 'aday' => $candidate->id]);

        return back()->with('status', 'Aday anonimleştirildi.');
    }

    public function anonymizeDue(Request $request): RedirectResponse
    {
        $this->allow($request, 'ise_alim.delete');
        $count = 0;

        HrmCandidate::whereNull('anonymized_at')->whereNotNull('retention_until')->whereDate('retention_until', '<=', today()->toDateString())
            ->whereDoesntHave('applications', fn ($q) => $q->where('outcome', 'open'))->orderBy('id')->limit(500)->get()
            ->each(function (HrmCandidate $c) use (&$count) {
                $this->wipe($c);
                $count++;
            });

        $this->audit->tenant('hrm.employee_changed', "Saklama süresi dolan {$count} adayın kişisel verisi anonimleştirildi.", null, ['tur' => 'aday_saklama']);

        return back()->with('status', "{$count} aday anonimleştirildi.");
    }

    /** Adayı ve başvurularını tamamen siler. Personele dönüştürülmüş adayın personel kaydına dokunulmaz. */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.delete');
        $candidate = HrmCandidate::findOrFail($id);

        if ($candidate->applications()->where('outcome', 'open')->exists()) {
            throw ValidationException::withMessages(['candidate' => 'Süreci devam eden aday silinemez. Önce başvuruyu sonuçlandırın.']);
        }

        DB::transaction(function () use ($candidate) {
            $this->deleteFiles($candidate);
            $candidate->delete();
        });
        $this->audit->tenant('hrm.employee_changed', 'Bir aday kaydı silindi.', null, ['tur' => 'aday_saklama', 'aday' => $candidate->id]);

        return redirect()->route('hrm.ise_alim.candidates.index')->with('status', 'Aday silindi.');
    }

    // ── Yardımcılar ──

    private function wipe(HrmCandidate $c): void
    {
        DB::transaction(function () use ($c) {
            $this->deleteFiles($c);
            $c->update([
                'first_name' => 'Anonim', 'last_name' => 'Aday', 'email' => null, 'phone' => null, 'experience' => null, 'education' => null,
                'skills' => null, 'notes' => null, 'tags' => null, 'rating' => null, 'anonymized_at' => now(), 'retention_until' => null,
            ]);
            // görüşme notları ve ret/teklif yazıları da kişisel veri taşır
            $appIds = $c->applications()->pluck('id');
            DB::table('hrm_interviews')->whereIn('application_id', $appIds)->update(['notes' => null, 'location' => null]);
            HrmApplication::whereIn('id', $appIds)->update(['offer_amount' => null, 'offer_note' => null]);
            HrmApplicationEvent::whereIn('application_id', $appIds)->update(['note' => null]);
        });
    }

    private function deleteFiles(HrmCandidate $c): void
    {
        foreach ($c->files()->get() as $row) {
            if ($file = StoredFile::find($row->file_id)) {
                $this->files->delete($file);
            }
            $row->delete();
        }
    }

    private function attach(HrmCandidate $candidate, $upload, string $title, bool $resume): void
    {
        $stored = $this->files->store($upload, $candidate);
        HrmCandidateFile::create(['candidate_id' => $candidate->id, 'file_id' => $stored->id, 'title' => $title, 'is_resume' => $resume, 'uploaded_by_user_id' => auth('web')->id()]);
    }

    /** Yeni başvuru + aşama geçmişinin ilk satırı. */
    private function apply(HrmCandidate $candidate, ?int $postingId, ?string $appliedAt, string $note = 'Başvuru alındı'): HrmApplication
    {
        $app = HrmApplication::create([
            'candidate_id' => $candidate->id, 'posting_id' => $postingId, 'stage' => 'basvuru', 'outcome' => 'open',
            'applied_at' => $appliedAt ?: today()->toDateString(), 'created_by_user_id' => auth('web')->id(),
        ]);
        HrmApplicationEvent::create(['application_id' => $app->id, 'from_stage' => null, 'to_stage' => 'basvuru', 'note' => $note, 'user_id' => auth('web')->id()]);

        return $app;
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'], 'last_name' => ['required', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:191'], 'phone' => ['nullable', 'string', 'max:30'],
            'source' => ['nullable', 'string', 'max:60'],
            'experience' => ['nullable', 'string', 'max:5000'], 'education' => ['nullable', 'string', 'max:5000'], 'skills' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'], 'tags' => ['nullable', 'string', 'max:255'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
        ], ['first_name.required' => 'Ad gerekli.', 'last_name.required' => 'Soyad gerekli.', 'email.email' => 'Geçerli bir e-posta girin.', 'rating.between' => 'Değerlendirme 1 ile 5 arasında olmalı.']);

        foreach ($data as $k => $v) {
            $data[$k] = is_string($v) ? (trim($v) === '' ? null : trim($v)) : ($v === '' ? null : $v);
        }
        if (! $this->poolOn()) {
            unset($data['tags']);
        }

        return $data;
    }

    private function openPostings()
    {
        return HrmJobPosting::whereIn('status', ['open', 'paused'])->orderBy('title')->get(['id', 'title']);
    }

    private function poolOn(): bool
    {
        return $this->settings->featureEnabled('ise_alim', 'aday_havuzu');
    }

    private function retentionMonths(): int
    {
        return max(1, (int) ($this->settings->row()->candidate_retention_months ?? 24));
    }
}
