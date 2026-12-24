<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmEmployeeHistory;
use Modules\Hrm\Models\HrmProcess;
use Modules\Hrm\Models\HrmProcessAsset;
use Modules\Hrm\Models\HrmProcessTask;
use Modules\Hrm\Models\HrmProcessTemplate;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;

/**
 * Modül 6: işe başlama ve işten ayrılma süreçleri. Rota: /ik/surecler
 *
 * Kurallar:
 *  - Süreçler rolün kapsamına göre görünür; kapsam dışı süreç 404 verir.
 *  - Görev, zimmet ekleme ve işaretleme: "düzenleme" yetkisi. Süreç başlatma, notlar, şablonlar ve tamamlama: "oluşturma" yetkisi.
 *  - Çıkış görüşmesi / değerlendirme notları yalnızca "oluşturma" yetkisi olanlara (İK) gösterilir.
 *  - Ayrılış süreci tamamlanınca personel "ayrıldı" olur; kaydı hiçbir zaman silinmez, istenirse arşivlenir.
 *  - Açık görev ya da teslim edilmemiş zimmet varken süreç tamamlanamaz.
 */
class ProcessController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $kind = (string) $request->query('tur', 'all');
        $kind = array_key_exists($kind, HrmProcess::KINDS) ? $kind : 'all';
        $status = (string) $request->query('durum', HrmProcess::OPEN);
        $status = array_key_exists($status, HrmProcess::STATUS_LABELS) || $status === 'all' ? $status : HrmProcess::OPEN;

        $query = $this->processes()->with('employee')
            ->withCount(['tasks', 'tasks as done_tasks_count' => fn ($q) => $q->where('is_done', true)])
            ->orderByRaw("case when status = 'open' then 0 else 1 end")->orderBy('process_date')->orderByDesc('id');

        if ($kind !== 'all') {
            $query->where('kind', $kind);
        }
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        return view('hrm::surecler.index', [
            'processes' => $query->paginate(25)->withQueryString(),
            'filters' => ['kind' => $kind, 'status' => $status],
            'canCreate' => $this->access->can('surecler.create'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->allow($request, 'surecler.create');

        return view('hrm::surecler.create', [
            'employees' => $this->scope->query()->orderBy('first_name')->orderBy('last_name')->limit(1500)->get(),
            'templates' => HrmProcessTemplate::where('is_active', true)->orderBy('name')->get(),
            'onboarding' => $this->kindOn(HrmProcess::ONBOARDING),
            'offboarding' => $this->kindOn(HrmProcess::OFFBOARDING),
            'kind' => $request->query('tur'),
            'employeeId' => (int) $request->query('personel', 0),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request, 'surecler.create');

        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'kind' => ['required', 'in:onboarding,offboarding'],
            'process_date' => ['required', 'date'],
            'template_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
            'handover_employee_id' => ['nullable', 'integer'],
        ], ['employee_id.required' => 'Personel seçin.', 'kind.required' => 'Süreç türünü seçin.', 'process_date.required' => 'Tarih gerekli.']);

        if (! $this->kindOn($data['kind'])) {
            throw ValidationException::withMessages(['kind' => 'Bu süreç türü kapalı.']);
        }

        $employee = $this->scope->query()->find((int) $data['employee_id']);
        if (! $employee) {
            throw ValidationException::withMessages(['employee_id' => 'Bu personel için süreç başlatamazsınız.']);
        }

        if (HrmProcess::where('employee_id', $employee->id)->where('kind', $data['kind'])->where('status', HrmProcess::OPEN)->exists()) {
            throw ValidationException::withMessages(['employee_id' => 'Bu personelin aynı türde devam eden bir süreci var.']);
        }

        $handover = null;
        if (! empty($data['handover_employee_id'])) {
            $handover = $this->scope->query()->find((int) $data['handover_employee_id']);
            if (! $handover || $handover->id === $employee->id) {
                throw ValidationException::withMessages(['handover_employee_id' => 'İş devri için geçerli bir personel seçin.']);
            }
        }

        $template = null;
        if (! empty($data['template_id'])) {
            $template = HrmProcessTemplate::where('is_active', true)->where('kind', $data['kind'])->find((int) $data['template_id']);
            if (! $template) {
                throw ValidationException::withMessages(['template_id' => 'Geçerli bir şablon seçin.']);
            }
        }

        $date = Carbon::parse($data['process_date'])->startOfDay();

        $process = DB::transaction(function () use ($data, $employee, $handover, $template, $date, $request) {
            $process = HrmProcess::create([
                'employee_id' => $employee->id, 'kind' => $data['kind'], 'status' => HrmProcess::OPEN, 'process_date' => $date->toDateString(),
                'reason' => $data['kind'] === HrmProcess::OFFBOARDING ? ($data['reason'] ?? null) : null,
                'handover_employee_id' => $data['kind'] === HrmProcess::OFFBOARDING ? $handover?->id : null,
                'template_id' => $template?->id, 'created_by_user_id' => $request->user('web')->id,
            ]);

            foreach ($template?->items ?? [] as $i => $item) {
                $process->tasks()->create([
                    'title' => $item->title, 'responsible' => $item->responsible,
                    'due_date' => $date->copy()->addDays((int) $item->due_days)->toDateString(), 'sort' => $i,
                ]);
            }

            return $process;
        });

        $this->log("{$employee->fullName()} için ".mb_strtolower(HrmProcess::KINDS[$process->kind], 'UTF-8').' süreci başlatıldı.', $process, ['tur' => 'surec', 'islem' => 'baslatildi']);

        return redirect()->route('hrm.surecler.show', ['id' => $process->id])->with('status', 'Süreç başlatıldı.');
    }

    public function show(Request $request, int $id): View
    {
        $process = $this->find($id);
        $process->load(['employee', 'handover', 'tasks.assignee', 'assets']);
        $canNotes = $this->canNotes();

        return view('hrm::surecler.show', [
            'process' => $process,
            'canUpdate' => $this->access->can('surecler.update') && $process->isOpen(),
            'canCreate' => $this->access->can('surecler.create'),
            'canDelete' => $this->access->can('surecler.delete'),
            'canNotes' => $canNotes,
            'employees' => $this->access->can('surecler.update') ? $this->scope->query()->orderBy('first_name')->orderBy('last_name')->limit(1500)->get() : collect(),
            'progress' => $process->progress(),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'surecler.create');
        $process = $this->findOpen($id);

        $data = $request->validate([
            'process_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'handover_employee_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], ['process_date.required' => 'Tarih gerekli.']);

        $update = ['process_date' => $data['process_date']];

        if ($process->kind === HrmProcess::OFFBOARDING) {
            $handover = null;
            if (! empty($data['handover_employee_id'])) {
                $handover = $this->scope->query()->find((int) $data['handover_employee_id']);
                if (! $handover || $handover->id === $process->employee_id) {
                    throw ValidationException::withMessages(['handover_employee_id' => 'İş devri için geçerli bir personel seçin.']);
                }
            }
            $update += ['reason' => $data['reason'] ?? null, 'handover_employee_id' => $handover?->id, 'notes' => $data['notes'] ?? null];
        }

        $process->update($update);
        $this->log("{$process->employee->fullName()} süreç bilgileri güncellendi.", $process, ['tur' => 'surec', 'islem' => 'guncellendi']);

        return back()->with('status', 'Süreç bilgileri kaydedildi.');
    }

    public function addTask(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'surecler.update');
        $process = $this->findOpen($id);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'responsible' => ['nullable', 'string', 'max:60'],
            'assignee_id' => ['nullable', 'integer'], 'due_date' => ['nullable', 'date'],
        ], ['title.required' => 'Görev başlığı gerekli.']);

        $assignee = null;
        if (! empty($data['assignee_id'])) {
            $assignee = $this->scope->query()->find((int) $data['assignee_id']);
            if (! $assignee) {
                throw ValidationException::withMessages(['assignee_id' => 'Görev sorumlusu olarak geçerli bir personel seçin.']);
            }
        }

        $process->tasks()->create([
            'title' => $data['title'], 'responsible' => $data['responsible'] ?? null, 'assignee_id' => $assignee?->id,
            'due_date' => $data['due_date'] ?? null, 'sort' => (int) $process->tasks()->max('sort') + 1,
        ]);
        $this->log("{$process->employee->fullName()} sürecine görev eklendi.", $process, ['tur' => 'surec', 'islem' => 'gorev_eklendi']);

        return back()->with('status', 'Görev eklendi.');
    }

    public function toggleTask(Request $request, int $id, int $task): RedirectResponse
    {
        $this->allow($request, 'surecler.update');
        $process = $this->findOpen($id);
        $t = $process->tasks()->findOrFail($task);

        $done = ! $t->is_done;
        $t->update(['is_done' => $done, 'done_at' => $done ? now() : null, 'done_by_user_id' => $done ? $request->user('web')->id : null]);
        $this->log("{$process->employee->fullName()} sürecinde bir görev ".($done ? 'tamamlandı' : 'yeniden açıldı').'.', $process, ['tur' => 'surec', 'islem' => $done ? 'gorev_tamam' : 'gorev_acik']);

        return back();
    }

    public function destroyTask(Request $request, int $id, int $task): RedirectResponse
    {
        $this->allow($request, 'surecler.update');
        $process = $this->findOpen($id);
        $process->tasks()->findOrFail($task)->delete();
        $this->log("{$process->employee->fullName()} sürecinden görev silindi.", $process, ['tur' => 'surec', 'islem' => 'gorev_silindi']);

        return back()->with('status', 'Görev silindi.');
    }

    public function addAsset(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'surecler.update');
        $process = $this->findOpen($id);

        if ($process->kind !== HrmProcess::OFFBOARDING) {
            throw ValidationException::withMessages(['name' => 'Zimmet yalnızca ayrılış sürecinde takip edilir.']);
        }

        $data = $request->validate(['name' => ['required', 'string', 'max:160']], ['name.required' => 'Zimmet adı gerekli.']);
        $process->assets()->create(['name' => $data['name']]);
        $this->log("{$process->employee->fullName()} sürecine zimmet eklendi.", $process, ['tur' => 'surec', 'islem' => 'zimmet_eklendi']);

        return back()->with('status', 'Zimmet eklendi.');
    }

    public function toggleAsset(Request $request, int $id, int $asset): RedirectResponse
    {
        $this->allow($request, 'surecler.update');
        $process = $this->findOpen($id);
        $a = $process->assets()->findOrFail($asset);
        $a->update(['returned_at' => $a->returned_at ? null : now()->toDateString()]);
        $this->log("{$process->employee->fullName()} sürecinde bir zimmet ".($a->returned_at ? 'teslim alındı' : 'teslim edilmedi olarak işaretlendi').'.', $process, ['tur' => 'surec', 'islem' => 'zimmet']);

        return back();
    }

    public function destroyAsset(Request $request, int $id, int $asset): RedirectResponse
    {
        $this->allow($request, 'surecler.update');
        $process = $this->findOpen($id);
        $process->assets()->findOrFail($asset)->delete();

        return back()->with('status', 'Zimmet kaydı silindi.');
    }

    public function complete(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'surecler.create');
        $process = $this->findOpen($id);
        $employee = $process->employee;

        if ($process->kind === HrmProcess::OFFBOARDING) {
            $this->allow($request, 'personel.update');
        }

        if ($process->tasks()->where('is_done', false)->exists()) {
            throw ValidationException::withMessages(['process' => 'Tamamlanmamış görevler var. Önce hepsini tamamlayın ya da gereksizse silin.']);
        }
        if ($process->assets()->whereNull('returned_at')->exists()) {
            throw ValidationException::withMessages(['process' => 'Teslim edilmemiş zimmet var.']);
        }
        if ($process->kind === HrmProcess::OFFBOARDING && $employee->isActive() && trim((string) $process->reason) === '') {
            throw ValidationException::withMessages(['process' => 'Tamamlamadan önce ayrılma nedenini girin.']);
        }

        $archive = $request->boolean('arsivle') && $process->kind === HrmProcess::OFFBOARDING;

        DB::transaction(function () use ($process, $employee, $archive) {
            $process->update(['status' => HrmProcess::DONE, 'completed_at' => now()]);
            $date = $process->process_date->toDateString();

            if ($process->kind === HrmProcess::OFFBOARDING && $employee->isActive()) {
                $employee->update(['status' => HrmEmployee::STATUS_LEFT, 'left_at' => $date, 'leave_reason' => $process->reason]);
                HrmEmployeeHistory::create([
                    'employee_id' => $employee->id, 'field' => 'status', 'from_label' => 'Aktif', 'to_label' => 'Ayrıldı',
                    'effective_date' => $date, 'note' => $process->reason, 'changed_by_user_id' => auth('web')->id(),
                ]);
            }

            if ($archive) {
                $employee->update(['archived_at' => now()]);
            }

            if ($process->kind === HrmProcess::ONBOARDING && $employee->hire_date === null) {
                $employee->update(['hire_date' => $date]);
            }
        });

        $this->log("{$employee->fullName()} için ".mb_strtolower(HrmProcess::KINDS[$process->kind], 'UTF-8').' süreci tamamlandı.', $process, ['tur' => 'surec', 'islem' => 'tamamlandi', 'arsiv' => $archive]);

        return redirect()->route('hrm.surecler.show', ['id' => $process->id])->with('status', $process->kind === HrmProcess::OFFBOARDING
            ? 'Süreç tamamlandı. Personel ayrıldı olarak işaretlendi; kaydı ve geçmişi korunuyor.' : 'Süreç tamamlandı.');
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'surecler.create');
        $process = $this->findOpen($id);
        $process->update(['status' => HrmProcess::CANCELLED]);
        $this->log("{$process->employee->fullName()} süreci iptal edildi.", $process, ['tur' => 'surec', 'islem' => 'iptal']);

        return redirect()->route('hrm.surecler.index')->with('status', 'Süreç iptal edildi.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'surecler.delete');
        $process = $this->find($id);

        if ($process->status !== HrmProcess::CANCELLED) {
            throw ValidationException::withMessages(['process' => 'Yalnızca iptal edilmiş süreçler silinebilir; tamamlanan süreçler kayıt olarak kalır.']);
        }

        $name = $process->employee->fullName();
        $this->log("{$name} iptal edilmiş süreci silindi.", $process, ['tur' => 'surec', 'islem' => 'silindi']);
        $process->delete();

        return redirect()->route('hrm.surecler.index')->with('status', 'Süreç silindi.');
    }

    // ── Şablonlar ──────────────────────────────────────────────────────────

    public function templates(Request $request): View
    {
        $this->allow($request, 'surecler.create');

        return view('hrm::surecler.templates', [
            'templates' => HrmProcessTemplate::with('items')->orderBy('kind')->orderBy('name')->get(),
            'canDelete' => $this->access->can('surecler.delete'),
        ]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $this->allow($request, 'surecler.create');
        [$data, $items] = $this->templateInput($request, null);

        DB::transaction(function () use ($data, $items) {
            $template = HrmProcessTemplate::create($data + ['is_active' => true]);
            $this->saveItems($template, $items);
        });
        $this->audit->tenant('hrm.employee_changed', "“{$data['name']}” süreç şablonu eklendi.", null, ['tur' => 'surec_sablonu']);

        return redirect()->route('hrm.surecler.templates')->with('status', 'Şablon eklendi.');
    }

    public function updateTemplate(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'surecler.create');
        $template = HrmProcessTemplate::findOrFail($id);
        [$data, $items] = $this->templateInput($request, $template);

        DB::transaction(function () use ($template, $data, $items) {
            $template->update(['name' => $data['name']]);
            $template->items()->delete();
            $this->saveItems($template, $items);
        });
        $this->audit->tenant('hrm.employee_changed', "“{$template->name}” süreç şablonu güncellendi.", $template, ['tur' => 'surec_sablonu']);

        return redirect()->route('hrm.surecler.templates')->with('status', 'Şablon güncellendi.');
    }

    public function toggleTemplate(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'surecler.create');
        $template = HrmProcessTemplate::findOrFail($id);
        $template->update(['is_active' => ! $template->is_active]);

        return back()->with('status', $template->is_active ? 'Şablon aktif edildi.' : 'Şablon pasif yapıldı.');
    }

    public function destroyTemplate(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'surecler.delete');
        $template = HrmProcessTemplate::findOrFail($id);
        $name = $template->name;
        $template->delete();   // başlamış süreçlerin görevleri kopya olduğu için etkilenmez
        $this->audit->tenant('hrm.employee_changed', "“{$name}” süreç şablonu silindi.", null, ['tur' => 'surec_sablonu']);

        return back()->with('status', 'Şablon silindi.');
    }

    // ── Yardımcılar ────────────────────────────────────────────────────────

    /** @return array{0: array{kind:string,name:string}, 1: array<int, array{title:string,responsible:?string,due_days:int}>} */
    private function templateInput(Request $request, ?HrmProcessTemplate $template): array
    {
        $rules = ['name' => ['required', 'string', 'max:120'], 'items' => ['required', 'string', 'max:5000']];
        if (! $template) {
            $rules['kind'] = ['required', 'in:onboarding,offboarding'];
        }
        $data = $request->validate($rules, ['name.required' => 'Şablon adı gerekli.', 'items.required' => 'En az bir görev satırı girin.', 'kind.required' => 'Şablon türünü seçin.']);

        $kind = $template?->kind ?? $data['kind'];
        $dup = HrmProcessTemplate::where('kind', $kind)->where('name', $data['name'])->when($template, fn ($q) => $q->where('id', '!=', $template->id))->exists();
        if ($dup) {
            throw ValidationException::withMessages(['name' => 'Bu türde aynı adlı bir şablon var.']);
        }

        $items = [];
        foreach (preg_split('/\r\n|\r|\n/', $data['items']) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $title = mb_substr($parts[0], 0, 160);
            if ($title === '') {
                continue;
            }
            $days = isset($parts[2]) && preg_match('/^-?\d{1,3}$/', $parts[2]) ? (int) $parts[2] : 0;
            $items[] = ['title' => $title, 'responsible' => ($parts[1] ?? '') !== '' ? mb_substr($parts[1], 0, 60) : null, 'due_days' => $days];
        }

        if (! $items) {
            throw ValidationException::withMessages(['items' => 'En az bir görev satırı girin.']);
        }
        if (count($items) > 60) {
            throw ValidationException::withMessages(['items' => 'Bir şablonda en çok 60 görev olabilir.']);
        }

        return [['kind' => $kind, 'name' => $data['name']], $items];
    }

    private function saveItems(HrmProcessTemplate $template, array $items): void
    {
        foreach ($items as $i => $item) {
            $template->items()->create($item + ['sort' => $i]);
        }
    }

    private function kindOn(string $kind): bool
    {
        return $this->settings->featureEnabled('surecler', $kind === HrmProcess::ONBOARDING ? 'isebaslama' : 'ayrilma');
    }

    private function canNotes(): bool
    {
        return $this->access->isAdmin() || $this->access->can('surecler.create');
    }

    /** Kapsamdaki personelin süreçleri. */
    private function processes(): Builder
    {
        return HrmProcess::query()->whereIn('employee_id', $this->scope->query()->select('id'));
    }

    private function find(int $id): HrmProcess
    {
        return $this->processes()->findOrFail($id);
    }

    private function findOpen(int $id): HrmProcess
    {
        $process = $this->find($id)->load('employee');

        if (! $process->isOpen()) {
            throw ValidationException::withMessages(['process' => 'Bu süreç artık açık değil.']);
        }

        return $process;
    }

    private function log(string $description, HrmProcess $process, array $details): void
    {
        $this->audit->tenant('hrm.employee_changed', $description, $process, $details);
    }
}
