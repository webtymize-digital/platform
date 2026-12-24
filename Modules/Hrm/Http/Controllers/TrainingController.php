<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Files\FileStorage;
use App\Core\Files\Models\StoredFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmCertificate;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmTraining;
use Modules\Hrm\Models\HrmTrainingCategory;
use Modules\Hrm\Models\HrmTrainingFile;
use Modules\Hrm\Models\HrmTrainingParticipant;
use Modules\Hrm\Models\HrmTrainingSurvey;
use Modules\Hrm\Notifications\TrainingAssigned;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modül 9: eğitimler, kategoriler, katılımcılar, takvim, belgeler, personel eğitim geçmişi. Rota: /ik/egitim
 *
 *  - Eğitim oluşturma, düzenleme, iptal ve kategori yönetimi: yönetim (egitim.create/update + tüm kapsam).
 *  - Atama: egitim.create, yalnızca kapsamındaki personele. Katılım/tamamlama işaretleme: egitim.update, kapsamındaki katılımcılar.
 *  - Kapsamı tümü olmayan kullanıcı, yalnızca kapsamındaki personelin katıldığı eğitimleri ve yalnızca o katılımcıları görür.
 *  - Eğitimler silinmez (katılım geçmişi korunur): katılımcısız ve sertifikasız eğitim silinebilir, diğerleri iptal edilir.
 */
class TrainingController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit, private FileStorage $files) {}

    public function index(Request $request): View
    {
        $this->allow($request, 'egitim.view');

        $status = (string) $request->query('durum', 'all');
        $status = array_key_exists($status, HrmTraining::STATUS_LABELS) ? $status : 'all';
        $category = (int) $request->query('kategori', 0);
        $q = trim((string) $request->query('q', ''));

        $query = $this->visible()->with('category')->withCount('participants');
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if ($category > 0) {
            $query->where('category_id', $category);
        }
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('title', 'ilike', '%'.addcslashes($q, '%_\\').'%')->orWhere('trainer_name', 'ilike', '%'.addcslashes($q, '%_\\').'%'));
        }

        return view('hrm::egitim.index', [
            'trainings' => $query->orderByDesc('start_date')->orderByDesc('id')->paginate(25)->withQueryString(),
            'categories' => HrmTrainingCategory::orderBy('name')->get(),
            'filters' => ['status' => $status, 'category' => $category, 'q' => $q],
            'manage' => $this->manage(),
            'canCategory' => $this->manage(),
        ]);
    }

    public function calendar(Request $request): View
    {
        $this->allow($request, 'egitim.view');

        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('ay', '')) ? (string) $request->query('ay') : today()->format('Y-m');
        $first = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
        $items = $this->visible()->where('status', '!=', 'cancelled')->whereBetween('start_date', [$first->toDateString(), $first->copy()->endOfMonth()->toDateString()])
            ->orderBy('start_time')->get()->groupBy(fn ($t) => $t->start_date->toDateString());

        // Pazartesi başlangıçlı ay ızgarası
        $offset = ($first->dayOfWeekIso + 6) % 7;
        $cells = [];
        for ($i = 0; $i < $offset; $i++) {
            $cells[] = null;
        }
        for ($d = 1; $d <= $first->daysInMonth; $d++) {
            $date = $first->copy()->day($d);
            $cells[] = ['day' => $d, 'date' => $date->toDateString(), 'items' => $items->get($date->toDateString(), collect())];
        }

        return view('hrm::egitim.calendar', [
            'cells' => $cells, 'month' => $month, 'title' => $first->locale('tr')->translatedFormat('F Y'),
            'prev' => $first->copy()->subMonth()->format('Y-m'), 'next' => $first->copy()->addMonth()->format('Y-m'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->requireManage($request);

        return view('hrm::egitim.form', ['training' => new HrmTraining(['trainer_type' => 'internal']), 'categories' => HrmTrainingCategory::orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requireManage($request);
        $training = HrmTraining::create($this->validated($request) + ['status' => 'planned', 'created_by_user_id' => $request->user('web')->id]);
        $this->audit->tenant('hrm.employee_changed', "“{$training->title}” eğitimi oluşturuldu.", $training, ['tur' => 'egitim']);

        return redirect()->route('hrm.egitim.show', ['id' => $training->id])->with('status', 'Eğitim oluşturuldu.');
    }

    public function edit(Request $request, int $id): View
    {
        $this->requireManage($request);

        return view('hrm::egitim.form', ['training' => HrmTraining::findOrFail($id), 'categories' => HrmTrainingCategory::orderBy('name')->get()]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->requireManage($request);
        $training = HrmTraining::findOrFail($id);
        $training->update($this->validated($request));
        $this->audit->tenant('hrm.employee_changed', "“{$training->title}” eğitimi güncellendi.", $training, ['tur' => 'egitim']);

        return redirect()->route('hrm.egitim.show', ['id' => $training->id])->with('status', 'Eğitim güncellendi.');
    }

    public function show(Request $request, int $id): View
    {
        $this->allow($request, 'egitim.view');
        $training = $this->visible()->with('category')->findOrFail($id);
        $seesAll = $this->seesAll();
        $visibleIds = $this->scope->query()->select('id');

        $participants = $training->participants()->with('employee.department')->when(! $seesAll, fn ($q) => $q->whereIn('employee_id', $visibleIds))->get()
            ->sortBy(fn ($p) => mb_strtolower($p->employee->fullName()))->values();

        $own = $this->scope->own();
        $myParticipation = $own ? $training->participants()->where('employee_id', $own->id)->first() : null;
        $surveyOn = $this->settings->featureEnabled('egitim', 'anket');
        $canAssign = $this->access->can('egitim.create') && $training->status !== 'cancelled';

        $survey = null;
        if ($surveyOn && $this->manage()) {
            $rows = HrmTrainingSurvey::where('training_id', $training->id)->get();
            $survey = ['count' => $rows->count(), 'content' => $rows->isEmpty() ? null : round((float) $rows->avg('content_score'), 2), 'trainer' => $rows->isEmpty() ? null : round((float) $rows->avg('trainer_score'), 2),
                'comments' => $rows->pluck('comment')->filter()->values()];
        }

        return view('hrm::egitim.show', [
            'training' => $training, 'participants' => $participants, 'files' => $training->files()->orderBy('id')->get(),
            'manage' => $this->manage(), 'canMark' => $this->access->can('egitim.update') && $training->status !== 'cancelled', 'canAssign' => $canAssign,
            'canRemove' => $this->access->can('egitim.update'),
            'employees' => $canAssign ? $this->scope->query()->where('status', 'active')->whereNotIn('id', $training->participants()->select('employee_id'))->orderBy('first_name')->orderBy('last_name')->limit(1500)->get() : collect(),
            'departments' => $canAssign && $seesAll ? HrmDepartment::where('is_active', true)->orderBy('name')->get() : collect(),
            'surveyOn' => $surveyOn, 'survey' => $survey, 'myParticipation' => $myParticipation,
            'mySurvey' => $myParticipation ? HrmTrainingSurvey::where('training_id', $training->id)->where('employee_id', $own->id)->exists() : false,
        ]);
    }

    public function setStatus(Request $request, int $id): RedirectResponse
    {
        $this->requireManage($request);
        $training = HrmTraining::findOrFail($id);
        $status = $request->validate(['status' => ['required', Rule::in(array_keys(HrmTraining::STATUS_LABELS))]], ['status.required' => 'Durum seçin.'])['status'];

        $training->update(['status' => $status]);
        $this->audit->tenant('hrm.employee_changed', "“{$training->title}” eğitiminin durumu değişti: ".HrmTraining::STATUS_LABELS[$status].'.', $training, ['tur' => 'egitim']);

        return back()->with('status', 'Eğitim durumu güncellendi.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->requireManage($request);
        $training = HrmTraining::findOrFail($id);

        if ($training->participants()->exists() || HrmCertificate::where('training_id', $training->id)->exists()) {
            throw ValidationException::withMessages(['training' => 'Katılımcısı veya sertifikası olan eğitim silinemez, iptal edin (geçmiş korunur).']);
        }
        foreach ($training->files()->get() as $row) {
            $this->dropFile($row);
        }
        $title = $training->title;
        $training->delete();
        $this->audit->tenant('hrm.employee_changed', "“{$title}” eğitimi silindi.", null, ['tur' => 'egitim']);

        return redirect()->route('hrm.egitim.index')->with('status', 'Eğitim silindi.');
    }

    // ── Katılımcılar ──

    public function assign(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'egitim.create');
        $training = $this->visibleOrNew($id);

        if ($training->status === 'cancelled') {
            throw ValidationException::withMessages(['employee_ids' => 'İptal edilen eğitime atama yapılamaz.']);
        }

        $data = $request->validate(['employee_ids' => ['nullable', 'array', 'max:500'], 'employee_ids.*' => ['integer'], 'department_id' => ['nullable', 'integer']]);
        $ids = collect($data['employee_ids'] ?? [])->map(fn ($v) => (int) $v);

        if ($departmentId = (int) ($data['department_id'] ?? 0)) {
            $department = HrmDepartment::find($departmentId);
            if (! $department) {
                throw ValidationException::withMessages(['department_id' => 'Geçerli bir departman seçin.']);
            }
            $ids = $ids->merge($this->scope->query()->where('status', 'active')->whereIn('department_id', array_merge([$department->id], $department->descendantIds()))->pluck('id'));
        }

        $valid = $this->scope->query()->where('status', 'active')->whereIn('id', $ids->unique()->values())->pluck('id');
        if ($valid->isEmpty()) {
            throw ValidationException::withMessages(['employee_ids' => 'En az bir personel seçin.']);
        }

        $new = $valid->diff($training->participants()->pluck('employee_id'));
        $mail = $this->settings->featureEnabled('bildirim', 'eposta');
        $organization = app(\App\Core\Tenancy\CurrentOrganization::class)->getOrFail();

        foreach (HrmEmployee::with('membership')->whereIn('id', $new)->get() as $employee) {
            HrmTrainingParticipant::create(['training_id' => $training->id, 'employee_id' => $employee->id, 'assigned_by_user_id' => $request->user('web')->id]);
            if ($userId = $employee->membership?->user_id) {
                try {
                    \App\Models\User::find($userId)?->notify(new TrainingAssigned($organization, $training->title, $training->start_date->format('d.m.Y'), $mail));
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
        $this->audit->tenant('hrm.employee_changed', "“{$training->title}” eğitimine {$new->count()} personel atandı.", $training, ['tur' => 'egitim_atama']);

        return back()->with('status', $new->isEmpty() ? 'Seçilenler zaten atanmış.' : "{$new->count()} personel atandı.");
    }

    public function updateParticipant(Request $request, int $id, int $participantId): RedirectResponse
    {
        $this->allow($request, 'egitim.update');
        $training = $this->visibleOrNew($id);
        $participant = $this->participant($training, $participantId);

        $data = $request->validate(['attendance' => ['required', Rule::in(array_keys(HrmTrainingParticipant::ATTENDANCE_LABELS))], 'completed' => ['nullable', 'boolean']], ['attendance.required' => 'Katılım durumunu seçin.']);
        if ($training->status === 'cancelled') {
            throw ValidationException::withMessages(['attendance' => 'İptal edilen eğitimde işaretleme yapılamaz.']);
        }

        $completed = $request->boolean('completed') && $data['attendance'] === 'attended';
        if ($request->boolean('completed') && $data['attendance'] !== 'attended') {
            throw ValidationException::withMessages(['attendance' => 'Tamamlandı işaretlemek için personelin “Katıldı” olması gerekir.']);
        }

        $participant->update(['attendance' => $data['attendance'], 'completed' => $completed, 'completed_at' => $completed ? ($participant->completed_at ?? now()) : null]);
        $this->audit->tenant('hrm.employee_changed', "“{$training->title}” eğitiminde bir katılım durumu güncellendi.", $training, ['tur' => 'egitim_katilim']);

        return back()->with('status', 'Katılım durumu güncellendi.');
    }

    public function removeParticipant(Request $request, int $id, int $participantId): RedirectResponse
    {
        $this->allow($request, 'egitim.update');
        $training = $this->visibleOrNew($id);
        $participant = $this->participant($training, $participantId);

        if ($participant->attendance !== 'pending' || $participant->completed) {
            throw ValidationException::withMessages(['participant' => 'Katılım işaretlenmiş kayıt çıkarılamaz (eğitim geçmişi korunur).']);
        }
        $participant->delete();
        $this->audit->tenant('hrm.employee_changed', "“{$training->title}” eğitiminden bir katılımcı çıkarıldı.", $training, ['tur' => 'egitim_atama']);

        return back()->with('status', 'Katılımcı çıkarıldı.');
    }

    // ── Belgeler ──

    public function upload(Request $request, int $id): RedirectResponse
    {
        $this->requireManage($request);
        $training = HrmTraining::findOrFail($id);
        $data = $request->validate(['file' => ['required', 'file', 'max:20480'], 'title' => ['nullable', 'string', 'max:150']], ['file.required' => 'Bir dosya seçin.', 'file.max' => 'Dosya en fazla 20 MB olabilir.']);

        $upload = $request->file('file');
        $title = trim((string) ($data['title'] ?? '')) ?: mb_substr(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME) ?: 'Belge', 0, 150);
        $stored = $this->files->store($upload, $training);
        HrmTrainingFile::create(['training_id' => $training->id, 'file_id' => $stored->id, 'title' => $title, 'uploaded_by_user_id' => $request->user('web')->id]);
        $this->audit->tenant('hrm.document_changed', "“{$training->title}” eğitimine belge eklendi.", $training, ['tur' => 'egitim_belgesi']);

        return back()->with('status', 'Belge eklendi.');
    }

    public function download(Request $request, int $id, int $fileId): StreamedResponse
    {
        $this->allow($request, 'egitim.view');
        $training = $this->visible()->findOrFail($id);
        $row = HrmTrainingFile::where('training_id', $training->id)->findOrFail($fileId);

        return $this->files->download(StoredFile::findOrFail($row->file_id));
    }

    public function deleteFile(Request $request, int $id, int $fileId): RedirectResponse
    {
        $this->requireManage($request);
        $training = HrmTraining::findOrFail($id);
        $this->dropFile(HrmTrainingFile::where('training_id', $training->id)->findOrFail($fileId));
        $this->audit->tenant('hrm.document_changed', "“{$training->title}” eğitiminden belge silindi.", $training, ['tur' => 'egitim_belgesi']);

        return back()->with('status', 'Belge silindi.');
    }

    // ── Kategoriler ──

    public function storeCategory(Request $request): RedirectResponse
    {
        $this->requireManage($request);
        $name = trim($request->validate(['name' => ['required', 'string', 'max:100']], ['name.required' => 'Kategori adı gerekli.'])['name']);

        if (HrmTrainingCategory::where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => 'Bu kategori zaten var.']);
        }
        HrmTrainingCategory::create(['name' => $name]);
        $this->audit->tenant('hrm.employee_changed', "“{$name}” eğitim kategorisi eklendi.", null, ['tur' => 'egitim_kategorisi']);

        return back()->with('status', 'Kategori eklendi.');
    }

    public function destroyCategory(Request $request, int $id): RedirectResponse
    {
        $this->requireManage($request);
        $category = HrmTrainingCategory::findOrFail($id);
        $category->delete();   // eğitimlerin kategorisi boşalır (nullOnDelete), eğitimler silinmez
        $this->audit->tenant('hrm.employee_changed', "“{$category->name}” eğitim kategorisi silindi.", null, ['tur' => 'egitim_kategorisi']);

        return back()->with('status', 'Kategori silindi.');
    }

    // ── Personel eğitim geçmişi ──

    public function history(Request $request, int $employeeId): View
    {
        $this->allow($request, 'egitim.view');

        return $this->historyView($this->scope->find($employeeId));
    }

    public function mine(Request $request): View
    {
        $this->allow($request, 'egitim.view');
        $own = $this->scope->own();
        abort_unless($own, 404);

        return $this->historyView($own);
    }

    // ── Yardımcılar ──

    private function historyView(HrmEmployee $employee): View
    {
        $rows = HrmTrainingParticipant::with('training.category')->where('employee_id', $employee->id)->get()->sortByDesc(fn ($p) => $p->training->start_date->toDateString())->values();
        $surveyed = HrmTrainingSurvey::where('employee_id', $employee->id)->pluck('training_id')->all();
        $hours = $rows->filter(fn ($p) => $p->completed)->sum(fn ($p) => (float) $p->training->duration_hours);
        $days = (int) ($this->settings->row()->certificate_reminder_days ?? 30);

        return view('hrm::egitim.history', [
            'employee' => $employee, 'rows' => $rows, 'surveyed' => $surveyed, 'hours' => $hours,
            'certificates' => $this->settings->featureEnabled('egitim', 'sertifika') ? HrmCertificate::where('employee_id', $employee->id)->orderByDesc('valid_until')->get() : collect(),
            'days' => $days, 'surveyOn' => $this->settings->featureEnabled('egitim', 'anket'), 'isOwn' => $employee->id === $this->scope->own()?->id,
        ]);
    }

    /** Kullanıcının görebildiği eğitimler: tüm kapsamda hepsi; değilse kapsamındaki personelin katıldıkları. */
    private function visible(): Builder
    {
        $query = HrmTraining::query();

        return $this->seesAll() ? $query : $query->whereHas('participants', fn ($p) => $p->whereIn('employee_id', $this->scope->query()->select('id')));
    }

    private function visibleOrNew(int $id): HrmTraining
    {
        return $this->visible()->findOrFail($id);
    }

    private function participant(HrmTraining $training, int $participantId): HrmTrainingParticipant
    {
        return HrmTrainingParticipant::where('training_id', $training->id)->whereIn('employee_id', $this->scope->query()->select('id'))->findOrFail($participantId);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'category_id' => ['nullable', 'integer'], 'description' => ['nullable', 'string', 'max:5000'],
            'start_date' => ['required', 'date'], 'start_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'], 'duration_hours' => ['nullable', 'numeric', 'min:0.5', 'max:9999'],
            'location' => ['nullable', 'string', 'max:160'], 'trainer_type' => ['required', Rule::in(['internal', 'external'])], 'trainer_name' => ['nullable', 'string', 'max:120'],
            'trainer_info' => ['nullable', 'string', 'max:2000'], 'is_mandatory' => ['nullable', 'boolean'],
        ], ['title.required' => 'Eğitim adı gerekli.', 'start_date.required' => 'Eğitim tarihi gerekli.', 'start_time.regex' => 'Saat SS:DD biçiminde olmalı.', 'duration_hours.min' => 'Süre en az 0,5 saat olmalı.']);

        $categoryId = ($data['category_id'] ?? '') === '' ? null : (int) $data['category_id'];
        if ($categoryId !== null && ! HrmTrainingCategory::whereKey($categoryId)->exists()) {
            throw ValidationException::withMessages(['category_id' => 'Geçerli bir kategori seçin.']);
        }
        $clean = fn ($v) => trim((string) ($v ?? '')) === '' ? null : trim((string) $v);

        return [
            'title' => trim($data['title']), 'category_id' => $categoryId, 'description' => $clean($data['description'] ?? null), 'start_date' => $data['start_date'],
            'start_time' => $clean($data['start_time'] ?? null), 'duration_hours' => ($data['duration_hours'] ?? '') === '' ? null : $data['duration_hours'],
            'location' => $clean($data['location'] ?? null), 'trainer_type' => $data['trainer_type'], 'trainer_name' => $clean($data['trainer_name'] ?? null),
            'trainer_info' => $clean($data['trainer_info'] ?? null), 'is_mandatory' => $request->boolean('is_mandatory'),
        ];
    }

    private function dropFile(HrmTrainingFile $row): void
    {
        if ($file = StoredFile::find($row->file_id)) {
            $this->files->delete($file);
        }
        $row->delete();
    }

    private function seesAll(): bool
    {
        return $this->access->isAdmin() || $this->access->scope() === 'all';
    }

    private function manage(): bool
    {
        return $this->access->can('egitim.create') && $this->access->can('egitim.update') && $this->seesAll();
    }

    private function requireManage(Request $request): void
    {
        $this->allow($request, 'egitim.view');
        abort_unless($this->manage(), 403);
    }
}
