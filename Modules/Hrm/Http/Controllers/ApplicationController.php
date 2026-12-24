<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmApplication;
use Modules\Hrm\Models\HrmApplicationEvent;
use Modules\Hrm\Models\HrmCandidate;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmEmployeeHistory;
use Modules\Hrm\Models\HrmInterview;
use Modules\Hrm\Models\HrmJobPosting;
use Modules\Hrm\Support\EmployeeNumbers;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;

/**
 * Modül 5.3: başvuru takibi, görüşmeler, teklif ve işe alım. Rota: /ik/ise-alim
 *
 *  - Her başvuru ayrı takip edilir; aynı aday birden çok ilana başvurabilir. Aynı ilana ikinci açık başvuru yapılamaz.
 *  - Aşama değişiklikleri silinmeyen geçmişe yazılır.
 *  - Teklif tutarı şifreli saklanır, yalnızca "ücret bilgilerini görme" yetkisi olan görür ve girer; işlem kaydına yazılmaz.
 *  - İşe alım: aday personel kaydına dönüştürülürken ad, iletişim, ilan bilgileri (departman, pozisyon, çalışma şekli) otomatik taşınır.
 */
class ApplicationController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private HrmSettings $settings, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->allow($request, 'ise_alim.view');
        $postingId = (int) $request->query('ilan', 0);
        $show = (string) $request->query('goster', 'open');
        $show = in_array($show, ['open', 'closed'], true) ? $show : 'open';

        $query = HrmApplication::with(['candidate', 'posting'])->whereHas('candidate', fn ($q) => $q->whereNull('anonymized_at'));
        $query = $show === 'open' ? $query->where('outcome', 'open') : $query->where('outcome', '!=', 'open');
        if ($postingId > 0) {
            $query->where('posting_id', $postingId);
        }

        $apps = $query->orderByDesc('id')->limit(400)->get();

        return view('hrm::ise_alim.index', [
            'columns' => collect(HrmApplication::STAGES)->map(fn ($label, $key) => ['label' => $label, 'apps' => $apps->where('stage', $key)->values()]),
            'closed' => $show === 'closed' ? $apps : collect(),
            'show' => $show,
            'postingId' => $postingId,
            'postings' => HrmJobPosting::orderByDesc('id')->limit(200)->get(['id', 'title']),
            'canCreate' => $this->access->can('ise_alim.create'),
            'canUpdate' => $this->access->can('ise_alim.update'),
            'limited' => $apps->count() >= 400,
        ]);
    }

    /** Var olan adayı bir ilana başvurtur (ayrı bir başvuru olarak). */
    public function store(Request $request, int $candidateId): RedirectResponse
    {
        $this->allow($request, 'ise_alim.create');
        $candidate = HrmCandidate::whereNull('anonymized_at')->findOrFail($candidateId);
        $data = $request->validate(['posting_id' => ['required', 'integer'], 'applied_at' => ['nullable', 'date']], ['posting_id.required' => 'İlan seçin.']);

        $posting = HrmJobPosting::find((int) $data['posting_id']);
        if (! $posting) {
            throw ValidationException::withMessages(['posting_id' => 'Geçerli bir ilan seçin.']);
        }
        if ($candidate->applications()->where('posting_id', $posting->id)->where('outcome', 'open')->exists()) {
            throw ValidationException::withMessages(['posting_id' => 'Bu aday bu ilana zaten başvurmuş, süreci devam ediyor.']);
        }

        $app = HrmApplication::create(['candidate_id' => $candidate->id, 'posting_id' => $posting->id, 'stage' => 'basvuru', 'outcome' => 'open',
            'applied_at' => $data['applied_at'] ?? today()->toDateString(), 'created_by_user_id' => $request->user('web')->id]);
        $this->event($app, null, 'basvuru', 'Başvuru alındı');
        $this->audit->tenant('hrm.employee_changed', "“{$candidate->fullName()}” adayı “{$posting->title}” ilanına başvurdu.", $app, ['tur' => 'basvuru']);

        return back()->with('status', 'Başvuru eklendi.');
    }

    public function move(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        $app = $this->open($id);
        $data = $request->validate(['stage' => ['required', Rule::in(['basvuru', 'on_degerlendirme', 'gorusme', 'degerlendirme', 'teklif'])], 'note' => ['nullable', 'string', 'max:255']],
            ['stage.required' => 'Aşama seçin.', 'stage.in' => 'İşe alım aşamasına yalnızca “İşe al” ile geçilir.']);

        if ($data['stage'] !== $app->stage) {
            $from = $app->stage;
            $app->update(['stage' => $data['stage']]);
            $this->event($app, $from, $data['stage'], $data['note'] ?? null);
            $this->audit->tenant('hrm.employee_changed', "“{$app->candidate->fullName()}” başvurusu “".HrmApplication::STAGES[$data['stage']]."” aşamasına alındı.", $app, ['tur' => 'basvuru']);
        }

        return back()->with('status', 'Aşama güncellendi.');
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        return $this->close($request, $id, 'rejected');
    }

    public function withdraw(Request $request, int $id): RedirectResponse
    {
        return $this->close($request, $id, 'withdrawn');
    }

    private function close(Request $request, int $id, string $outcome): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        $app = $this->open($id);
        $reason = trim((string) $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => $outcome === 'rejected' ? 'Ret nedeni gerekli.' : 'Neden gerekli.'])['reason']);

        $app->update(['outcome' => $outcome, 'reject_reason' => $reason, 'closed_at' => today()->toDateString()]);
        $this->event($app, $app->stage, $app->stage, ($outcome === 'rejected' ? 'Olumsuz sonuçlandı: ' : 'Adaydan vazgeçildi: ').$reason);
        $this->audit->tenant('hrm.employee_changed', "“{$app->candidate->fullName()}” başvurusu ".($outcome === 'rejected' ? 'olumsuz sonuçlandı' : 'adaydan vazgeçildi olarak kapatıldı').'.', $app, ['tur' => 'basvuru']);

        return back()->with('status', 'Başvuru kapatıldı.');
    }

    public function reopen(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        $app = HrmApplication::with('candidate')->findOrFail($id);

        if (! in_array($app->outcome, ['rejected', 'withdrawn'], true)) {
            throw ValidationException::withMessages(['application' => 'Yalnızca olumsuz ya da vazgeçilen başvuru yeniden açılır.']);
        }
        if ($app->candidate->isAnonymized()) {
            throw ValidationException::withMessages(['application' => 'Anonimleştirilmiş adayın başvurusu açılamaz.']);
        }

        $app->update(['outcome' => 'open', 'reject_reason' => null, 'closed_at' => null]);
        $this->event($app, $app->stage, $app->stage, 'Başvuru yeniden açıldı');

        return back()->with('status', 'Başvuru yeniden açıldı.');
    }

    // ── Teklif ──

    public function offer(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        $app = $this->open($id);
        $data = $request->validate([
            'offer_amount' => ['nullable', 'string', 'max:60'], 'offer_date' => ['nullable', 'date'],
            'offer_note' => ['nullable', 'string', 'max:255'], 'offer_status' => ['nullable', Rule::in(array_keys(HrmApplication::OFFER_STATUS_LABELS))],
        ]);

        $update = [
            'offer_date' => ($data['offer_date'] ?? '') ?: null, 'offer_note' => trim((string) ($data['offer_note'] ?? '')) ?: null,
            'offer_status' => ($data['offer_status'] ?? '') ?: null,
        ];
        if ($this->access->can('alan.ucret')) {
            $update['offer_amount'] = trim((string) ($data['offer_amount'] ?? '')) ?: null;
        }

        $app->update($update);
        if ($app->stage !== 'teklif' && in_array($app->stage, ['basvuru', 'on_degerlendirme', 'gorusme', 'degerlendirme'], true)) {
            $from = $app->stage;
            $app->update(['stage' => 'teklif']);
            $this->event($app, $from, 'teklif', 'Teklif bilgisi girildi');
        }
        $this->audit->tenant('hrm.employee_changed', "“{$app->candidate->fullName()}” için teklif bilgisi güncellendi.", $app, ['tur' => 'teklif']);

        return back()->with('status', 'Teklif bilgisi kaydedildi.');
    }

    // ── İşe alım ──

    public function hire(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        $app = $this->open($id)->load('posting');
        $candidate = $app->candidate;
        $convert = $request->boolean('create_employee');

        $rules = ['create_employee' => ['nullable', 'boolean']];
        if ($convert) {
            $rules += ['hire_date' => ['required', 'date'], 'employee_number' => ['nullable', 'string', 'max:30']];
        }
        $data = $request->validate($rules, ['hire_date.required' => 'İşe giriş tarihi gerekli.']);

        $employee = null;
        $manual = false;
        $number = '';
        if ($convert) {
            $this->allow($request, 'personel.create');
            abort_unless($this->settings->featureEnabled('ise_alim', 'personele_donustur'), 404);
            abort_unless($this->access->scope() === 'all', 403, 'Personel eklemek için tüm personel kapsamında bir role sahip olmalısınız.');

            if ($candidate->employee_id) {
                throw ValidationException::withMessages(['create_employee' => 'Bu aday zaten personele dönüştürülmüş.']);
            }

            $manual = $this->settings->personnelNumberMode() === 'manual';
            $number = trim((string) ($data['employee_number'] ?? ''));
            if ($manual && ($number === '' || HrmEmployee::where('employee_number', $number)->exists())) {
                throw ValidationException::withMessages(['employee_number' => $number === '' ? 'Personel numarası gerekli.' : 'Bu personel numarası kullanılıyor.']);
            }
        }

        DB::transaction(function () use ($app, $candidate, $convert, $data, &$employee, $manual, $number) {
            if ($convert) {
                $employee = $this->makeEmployee($app, $candidate, $data['hire_date'], $manual ? $number : EmployeeNumbers::next());
                $candidate->update(['employee_id' => $employee->id]);
            }

            $from = $app->stage;
            $app->update(['stage' => 'ise_alim', 'outcome' => 'hired', 'closed_at' => today()->toDateString(), 'offer_status' => $app->offer_status ?: ($app->offer_date ? 'accepted' : null)]);
            $this->event($app, $from, 'ise_alim', $convert ? 'İşe alındı, personel kaydı oluşturuldu' : 'İşe alındı');
        });

        $this->audit->tenant('hrm.employee_changed', "“{$candidate->fullName()}” işe alındı".($employee ? ' ve personel kaydına dönüştürüldü.' : '.'), $employee ?? $app, ['tur' => 'ise_alim', 'personel_no' => $employee?->employee_number]);

        if ($employee) {
            return redirect()->route('hrm.personel.show', ['employee' => $employee->id])->with('status', 'Aday işe alındı ve personel kaydı oluşturuldu.');
        }

        return back()->with('status', 'Aday işe alındı olarak işaretlendi.');
    }

    private function makeEmployee(HrmApplication $app, HrmCandidate $c, string $hireDate, string $number): HrmEmployee
    {
        $p = $app->posting;
        $employee = HrmEmployee::create([
            'employee_number' => $number, 'first_name' => $c->first_name, 'last_name' => $c->last_name, 'email' => $c->email, 'phone' => $c->phone,
            'hire_date' => $hireDate, 'department_id' => $p?->department_id, 'position_id' => $p?->position_id, 'employment_type' => $p?->employment_type,
            'status' => HrmEmployee::STATUS_ACTIVE,
        ]);

        $this->history($employee, 'status', 'İşe girdi', $hireDate, 'İşe alım sürecinden dönüştürüldü');
        if ($employee->department_id) {
            $this->history($employee, 'department', $employee->department()->first()?->name, $hireDate, 'İlk atama');
        }
        if ($employee->position_id) {
            $this->history($employee, 'position', $employee->position()->first()?->name, $hireDate, 'İlk atama');
        }
        if ($employee->employment_type) {
            $this->history($employee, 'employment_type', HrmEmployee::EMPLOYMENT_TYPES[$employee->employment_type] ?? $employee->employment_type, $hireDate, 'İlk atama');
        }

        return $employee;
    }

    private function history(HrmEmployee $e, string $field, ?string $to, string $date, string $note): void
    {
        HrmEmployeeHistory::create(['employee_id' => $e->id, 'field' => $field, 'from_label' => null, 'to_label' => $to, 'effective_date' => $date, 'note' => $note, 'changed_by_user_id' => auth('web')->id()]);
    }

    // ── Görüşmeler ──

    public function interviews(Request $request): View
    {
        $this->interviewGate($request, 'ise_alim.view');
        $when = (string) $request->query('zaman', 'upcoming');
        $when = in_array($when, ['upcoming', 'past'], true) ? $when : 'upcoming';

        $query = HrmInterview::with(['application.candidate', 'application.posting', 'interviewer'])
            ->whereHas('application.candidate', fn ($q) => $q->whereNull('anonymized_at'));
        $query = $when === 'upcoming' ? $query->where('scheduled_at', '>=', now()->startOfDay())->orderBy('scheduled_at') : $query->where('scheduled_at', '<', now()->startOfDay())->orderByDesc('scheduled_at');

        return view('hrm::ise_alim.interviews', ['rows' => $query->paginate(25)->withQueryString(), 'when' => $when, 'canUpdate' => $this->access->can('ise_alim.update')]);
    }

    public function storeInterview(Request $request, int $id): RedirectResponse
    {
        $this->interviewGate($request, 'ise_alim.create');
        $app = $this->open($id);
        $data = $this->interviewData($request);

        $interview = HrmInterview::create($data + ['application_id' => $app->id, 'created_by_user_id' => $request->user('web')->id]);

        if (in_array($app->stage, ['basvuru', 'on_degerlendirme'], true)) {
            $from = $app->stage;
            $app->update(['stage' => 'gorusme']);
            $this->event($app, $from, 'gorusme', 'Görüşme planlandı');
        }
        $this->audit->tenant('hrm.employee_changed', "“{$app->candidate->fullName()}” için görüşme planlandı ({$interview->scheduled_at->format('d.m.Y H:i')}).", $interview, ['tur' => 'gorusme']);

        return back()->with('status', 'Görüşme planlandı.');
    }

    public function updateInterview(Request $request, int $id): RedirectResponse
    {
        $this->interviewGate($request, 'ise_alim.update');
        $interview = HrmInterview::with('application.candidate')->findOrFail($id);
        $data = $this->interviewData($request, true);

        if (! \Illuminate\Support\Carbon::parse($data['scheduled_at'])->equalTo($interview->scheduled_at)) {
            $data['reminded_at'] = null;   // tarih değiştiyse hatırlatma yeniden gider
        }
        $interview->update($data);
        $this->audit->tenant('hrm.employee_changed', "“{$interview->application->candidate->fullName()}” görüşmesi güncellendi.", $interview, ['tur' => 'gorusme']);

        return back()->with('status', 'Görüşme güncellendi.');
    }

    public function destroyInterview(Request $request, int $id): RedirectResponse
    {
        $this->interviewGate($request, 'ise_alim.update');
        $interview = HrmInterview::with('application.candidate')->findOrFail($id);
        $interview->delete();
        $this->audit->tenant('hrm.employee_changed', "“{$interview->application->candidate->fullName()}” görüşmesi silindi.", null, ['tur' => 'gorusme']);

        return back()->with('status', 'Görüşme silindi.');
    }

    private function interviewData(Request $request, bool $withResult = false): array
    {
        $rules = [
            'scheduled_at' => ['required', 'date'], 'interviewer_id' => ['nullable', 'integer'],
            'location' => ['nullable', 'string', 'max:150'], 'notes' => ['nullable', 'string', 'max:5000'],
        ];
        if ($withResult) {
            $rules['result'] = ['required', Rule::in(array_keys(HrmInterview::RESULT_LABELS))];
        }
        $data = $request->validate($rules, ['scheduled_at.required' => 'Görüşme tarihi ve saati gerekli.']);

        if (! empty($data['interviewer_id']) && ! HrmEmployee::whereKey($data['interviewer_id'])->exists()) {
            throw ValidationException::withMessages(['interviewer_id' => 'Geçerli bir görüşmeci seçin.']);
        }

        return [
            'scheduled_at' => $data['scheduled_at'], 'interviewer_id' => ($data['interviewer_id'] ?? '') === '' ? null : $data['interviewer_id'],
            'location' => trim((string) ($data['location'] ?? '')) ?: null, 'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ] + ($withResult ? ['result' => $data['result']] : []);
    }

    private function interviewGate(Request $request, string $permission): void
    {
        abort_unless($this->settings->featureEnabled('ise_alim', 'gorusme'), 404);
        $this->allow($request, $permission);
    }

    // ── Yardımcılar ──

    private function open(int $id): HrmApplication
    {
        $app = HrmApplication::with('candidate')->findOrFail($id);

        if (! $app->isOpen()) {
            throw ValidationException::withMessages(['application' => 'Bu başvuru kapanmış. Önce yeniden açın.']);
        }
        if ($app->candidate->isAnonymized()) {
            throw ValidationException::withMessages(['application' => 'Anonimleştirilmiş adayın başvurusu değiştirilemez.']);
        }

        return $app;
    }

    private function event(HrmApplication $app, ?string $from, string $to, ?string $note): void
    {
        HrmApplicationEvent::create(['application_id' => $app->id, 'from_stage' => $from, 'to_stage' => $to, 'note' => $note, 'user_id' => auth('web')->id()]);
    }
}
