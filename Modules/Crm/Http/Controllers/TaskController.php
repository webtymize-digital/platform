<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Crm\Http\Controllers\Concerns\PreparesRecords;
use Modules\Crm\Models\Activity;
use Modules\Crm\Models\Task;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\Notifier;
use Modules\Crm\Support\Related;

class TaskController
{
    use PreparesRecords;

    public function __construct(private CrmAccess $access, private AuditLogger $audit, private Notifier $notifier) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $durum = (string) $request->query('durum', 'acik');
        $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query = $this->access->scope(Task::query())->with('owner.user:id,name')
            ->when($q !== '', fn ($x) => $x->where('title', $op, $this->like($q)))
            ->when($durum === 'acik', fn ($x) => $x->where('status', '!=', 'done'))
            ->when(isset(Task::STATUSES[$durum]), fn ($x) => $x->where('status', $durum))
            ->when($durum === 'gecikmis', fn ($x) => $x->where('status', '!=', 'done')->whereNotNull('due_at')->where('due_at', '<', now()))
            ->when(isset(Task::PRIORITIES[(string) $request->query('oncelik')]), fn ($x) => $x->where('priority', $request->query('oncelik')))
            ->when($request->query('benim') === '1', fn ($x) => $x->where('owner_membership_id', $this->access->membershipId()))
            ->when($request->filled('sorumlu') && $this->access->isAdmin(), fn ($x) => $x->where('owner_membership_id', (int) $request->query('sorumlu')))
            ->orderByRaw('case when status = ? then 1 else 0 end', ['done'])
            ->orderByRaw('case when due_at is null then 1 else 0 end')
            ->orderBy('due_at')->orderByDesc('id');

        $tasks = $query->paginate(25)->withQueryString();

        return view('crm::tasks.index', [
            'tasks' => $tasks, 'q' => $q, 'durum' => $durum, 'related' => Related::labelsFor($tasks->items(), $this->access),
            'owners' => $this->access->isAdmin() ? $this->access->assignableMemberships() : collect(),
            'canWrite' => $this->access->canWrite(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->access->canWrite(), 403);
        $task = new Task(['status' => 'assigned', 'priority' => 'normal', 'owner_membership_id' => $this->access->membershipId()]);
        $rel = Related::find($request->query('tur'), $request->query('kayit'), $this->access);
        if ($rel) {
            $task->related_type = $request->query('tur');
            $task->related_id = $rel->id;
        }

        return view('crm::tasks.form', $this->formData($task));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->canWrite(), 403);
        $data = $this->validated($request);

        $task = Task::create($data + ['created_by_membership_id' => $this->access->membershipId(), 'completed_at' => $data['status'] === 'done' ? now() : null]);
        if ($task->isDone()) {
            $this->logCompletion($task);
        }
        $this->audit->tenant('crm.task.created', "Görev oluşturuldu: {$task->title}", $task);
        $this->notifier->assigned($task, $this->access->membershipId());

        return redirect()->route('crm.tasks.show', $task->id)->with('status', 'Görev oluşturuldu.');
    }

    public function show(Request $request, int $task): View
    {
        $task = $this->find($task)->load('owner.user:id,name');
        $data = [
            'task' => $task, 'canEdit' => $this->access->canEdit($task), 'isAdmin' => $this->access->isAdmin(),
            'related' => Related::labelsFor([$task], $this->access),
        ];

        return $request->query('panel') === '1' ? view('crm::tasks.panel', $data) : view('crm::tasks.show', $data);
    }

    public function edit(int $task): View
    {
        return view('crm::tasks.form', $this->formData($this->find($task, true)));
    }

    public function update(Request $request, int $task): RedirectResponse
    {
        $task = $this->find($task, true);
        $data = $this->validated($request, $task);
        $previousOwner = $task->owner_membership_id;

        // Hatırlatma zamanı değişirse yeniden gönderilebilsin
        if (($data['remind_at']?->getTimestamp()) !== ($task->remind_at?->getTimestamp())) {
            $data['reminded_at'] = null;
        }
        $wasDone = $task->isDone();
        $data['completed_at'] = $data['status'] === 'done' ? ($task->completed_at ?? now()) : null;
        if ($task->due_at?->getTimestamp() !== $data['due_at']?->getTimestamp()) {
            $data['overdue_notified_at'] = null;
        }
        $task->update($data);
        if (! $wasDone && $task->isDone()) {
            $this->logCompletion($task);
        }
        $this->audit->tenant('crm.task.updated', "Görev güncellendi: {$task->title}", $task);
        if ($task->owner_membership_id !== $previousOwner) {
            $this->notifier->assigned($task, $this->access->membershipId());
        }

        return redirect()->route('crm.tasks.show', $task->id)->with('status', 'Görev güncellendi.');
    }

    /** Hızlı durum değişikliği (liste ve detaydan). */
    public function status(Request $request, int $task): RedirectResponse
    {
        $task = $this->find($task, true);
        $status = (string) $request->input('status');
        abort_unless(isset(Task::STATUSES[$status]), 422, 'Geçersiz durum.');

        $wasDone = $task->isDone();
        $task->update(['status' => $status, 'completed_at' => $status === 'done' ? ($task->completed_at ?? now()) : null]);
        if (! $wasDone && $task->isDone()) {
            $this->logCompletion($task);
        }
        $this->audit->tenant('crm.task.status', "Görev durumu değişti: {$task->title} → ".Task::STATUSES[$status], $task);

        return back()->with('status', 'Görev durumu güncellendi.');
    }

    public function destroy(int $task): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $task = $this->find($task);
        $this->audit->tenant('crm.task.deleted', "Görev silindi: {$task->title}", $task);
        $task->delete();

        return redirect()->route('crm.tasks.index')->with('status', 'Görev silindi.');
    }

    /** Tamamlanan görev, bağlı kaydın aktivite geçmişine not olarak düşer. */
    private function logCompletion(Task $task): void
    {
        if (! $task->related_type || ! $task->related_id) {
            return;
        }
        Activity::create([
            'type' => 'note', 'subject' => 'Görev tamamlandı: '.$task->title, 'occurred_at' => now(),
            'related_type' => $task->related_type, 'related_id' => $task->related_id,
            'created_by_membership_id' => $this->access->membershipId(),
        ]);
    }

    private function find(int $id, bool $forEdit = false): Task
    {
        $task = Task::find($id);
        abort_if($task === null || ! $this->access->canSee($task), 404);
        if ($forEdit) {
            abort_unless($this->access->canEdit($task), 403);
        }

        return $task;
    }

    private function formData(Task $task): array
    {
        return [
            'task' => $task,
            'owners' => $this->access->assignableMemberships(),
            'related' => Related::labelsFor([$task], $this->access),
        ];
    }

    private function validated(Request $request, ?Task $current = null): array
    {
        $v = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'in:'.implode(',', array_keys(Task::STATUSES))],
            'priority' => ['nullable', 'in:'.implode(',', array_keys(Task::PRIORITIES))],
            'start_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'remind_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'related_type' => ['nullable', 'string', 'max:20'],
            'related_id' => ['nullable', 'integer'],
            'owner_membership_id' => ['nullable', 'integer'],
        ]);

        $type = $v['related_type'] ?? null;
        $relatedId = null;
        if ($type !== null && $type !== '') {
            $rel = Related::find($type, $v['related_id'] ?? null, $this->access);
            // Mevcut bağlantı değişmediyse (kayıt artık görünmese de) korunur
            if ($rel === null && ! ($current && $current->related_type === $type && (int) $current->related_id === (int) ($v['related_id'] ?? 0))) {
                abort(422, 'Geçersiz bağlı kayıt.');
            }
            $relatedId = isset($v['related_id']) ? (int) $v['related_id'] : null;
        } else {
            $type = null;
        }

        $owner = $v['owner_membership_id'] ?? null;
        if ($owner === null || $owner === '') {
            $owner = $current?->owner_membership_id ?? $this->access->membershipId();
        } else {
            abort_unless($this->access->assignableMemberships()->contains('id', (int) $owner), 422, 'Geçersiz sorumlu.');
            $owner = (int) $owner;
        }

        return [
            'title' => $v['title'],
            'description' => $v['description'] ?? null,
            'status' => $v['status'],
            'priority' => $v['priority'] ?? 'normal',
            'start_at' => $this->local($v['start_at'] ?? null),
            'due_at' => $this->local($v['due_at'] ?? null),
            'remind_at' => $this->local($v['remind_at'] ?? null),
            'related_type' => $relatedId ? $type : null,
            'related_id' => $relatedId,
            'owner_membership_id' => $owner,
        ];
    }

    /** Tarayıcıdan gelen yerel (İstanbul) saati uygulama saat dilimine çevirir. */
    private function local(?string $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d\TH:i', $value, 'Europe/Istanbul')->setTimezone(config('app.timezone'));
    }
}
