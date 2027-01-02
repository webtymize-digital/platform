<?php

namespace Modules\Projects\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Projects\Http\Controllers\Concerns\LoadsProjects;
use Modules\Projects\Models\ProjectActivity;
use Modules\Projects\Models\ProjectBoard;
use Modules\Projects\Models\ProjectColumn;
use Modules\Projects\Models\ProjectComment;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectSubtask;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Support\AutomationRunner;
use Modules\Projects\Support\BoardService;
use Modules\Projects\Support\Notifier;
use Modules\Projects\Support\TaskFiles;

/** Görevler: ekleme, sağ yan panel, düzenleme, taşıma, alt görev ve yorumlar. */
class TaskController
{
    use LoadsProjects;

    public function __construct(private BoardService $service, private Notifier $notifier, private AutomationRunner $automations) {}

    /** Sağ yan panelde "yeni görev" formu (sütundaki "Görev Ekle" ve sütun menüsü bunu açar). */
    public function create(Request $request, int $board): View|RedirectResponse
    {
        $board = $this->loadBoard($board, 'work');
        if (! $request->ajax()) {
            return redirect()->route('projects.boards.show', [$board->project_id, $board->id]);
        }
        $columns = ProjectColumn::where('board_id', $board->id)->where('is_active', true)->orderBy('position')->get();

        return view('projects::tasks.new', [
            'board' => $board,
            'project' => Project::findOrFail($board->project_id),
            'columns' => $columns,
            'columnId' => $columns->contains('id', (int) $request->query('sutun')) ? (int) $request->query('sutun') : $columns->first()?->id,
            'members' => \Modules\Projects\Models\ProjectMember::where('project_id', $board->project_id)->with('membership.user')->get(),
        ]);
    }

    public function store(Request $request, int $board): RedirectResponse|JsonResponse|View
    {
        $board = $this->loadBoard($board, 'work');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'column_id' => ['required', 'integer'],
            'description' => ['nullable', 'string', 'max:20000'],
            'priority' => ['nullable', Rule::in(array_keys(Project::PRIORITY_LABELS))],
            'assignee_membership_id' => ['nullable', 'integer'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);
        $column = ProjectColumn::where('board_id', $board->id)->findOrFail((int) $data['column_id']);
        if ($column->wip_limit !== null && ProjectTask::where('column_id', $column->id)->whereNull('archived_at')->count() >= $column->wip_limit) {
            throw \Illuminate\Validation\ValidationException::withMessages(['title' => "“{$column->name}” sütununun sınırı ({$column->wip_limit}) dolu."]);
        }
        $assignee = $data['assignee_membership_id'] ?? null;
        if ($assignee) {
            abort_unless(\Modules\Projects\Models\ProjectMember::where('project_id', $board->project_id)->where('membership_id', (int) $assignee)->exists(), 422, 'Sorumlu proje üyesi olmalı.');
        }
        $task = ProjectTask::create([
            'project_id' => $board->project_id, 'board_id' => $board->id, 'column_id' => $column->id,
            'title' => $data['title'], 'description' => $data['description'] ?? null, 'priority' => $data['priority'] ?? 'normal',
            'assignee_membership_id' => $assignee ?: null,
            'start_date' => $data['start_date'] ?? null, 'due_date' => $data['due_date'] ?? null,
            'position' => $this->service->nextTaskPosition($column->id),
            'completed_at' => $column->is_done ? now() : null,
            'created_by_membership_id' => $this->access()->membershipId(),
        ]);
        ProjectActivity::log($task->project_id, $task, 'task.created', "“{$task->title}” görevini oluşturdu");
        if ($task->assignee_membership_id) {
            $this->notifier->assigned($task, $this->access()->membershipId());
        }

        if ($request->ajax()) {
            return $this->panel($task->fresh());
        }

        return redirect()->route('projects.boards.show', [$board->project_id, $board->id]);
    }

    /** Yan panel: ajax ise yalnızca panel parçası, değilse panoyu görevi açık halde gösterir. */
    public function show(Request $request, int $task): View|RedirectResponse
    {
        $task = $this->loadTask($task);
        if (! $request->ajax()) {
            return redirect()->route('projects.boards.show', [$task->project_id, $task->board_id, 'gorev' => $task->id]);
        }

        return $this->panel($task);
    }

    public function update(Request $request, int $task): View|RedirectResponse
    {
        $task = $this->loadTask($task, 'work');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:20000'],
            'priority' => ['required', Rule::in(array_keys(Project::PRIORITY_LABELS))],
            'assignee_membership_id' => ['nullable', 'integer'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'column_id' => ['nullable', 'integer'],
        ]);

        $assignee = $data['assignee_membership_id'] ?? null;
        if ($assignee) {
            abort_unless(\Modules\Projects\Models\ProjectMember::where('project_id', $task->project_id)->where('membership_id', (int) $assignee)->exists(), 422, 'Sorumlu proje üyesi olmalı.');
        }
        $before = $task->only(['title', 'priority', 'assignee_membership_id', 'due_date']);
        $task->fill([
            'title' => $data['title'], 'description' => $data['description'] ?? null, 'priority' => $data['priority'],
            'assignee_membership_id' => $assignee ?: null,
            'start_date' => $data['start_date'] ?? null, 'due_date' => $data['due_date'] ?? null,
        ])->save();

        $moved = null;
        if (! empty($data['column_id']) && (int) $data['column_id'] !== $task->column_id) {
            $to = ProjectColumn::where('board_id', $task->board_id)->findOrFail((int) $data['column_id']);
            $moved = $this->service->move($task, $to);
            if ($moved === null) {
                ProjectActivity::log($task->project_id, $task, 'task.moved', "Görevi “{$to->name}” sütununa taşıdı");
                $this->fireMoved($task->fresh(), $to);
            }
        }
        if ($before['priority'] !== $task->priority) {
            ProjectActivity::log($task->project_id, $task, 'task.priority', 'Önceliği “'.(Project::PRIORITY_LABELS[$task->priority] ?? '').'” yaptı');
        }
        if ((int) $before['assignee_membership_id'] !== (int) $task->assignee_membership_id) {
            ProjectActivity::log($task->project_id, $task, 'task.assigned', $task->assignee ? 'Görevi '.$task->assignee->user->name.' kişisine atadı' : 'Görev atamasını kaldırdı');
        }
        if ((string) $before['due_date'] !== (string) $task->due_date) {
            // Teslim tarihi değiştiyse hatırlatmalar yeniden gönderilebilsin
            $task->update(['due_reminded_at' => null, 'overdue_reminded_at' => null]);
        }
        if ((int) $before['assignee_membership_id'] !== (int) $task->assignee_membership_id) {
            $this->notifier->assigned($task, $this->access()->membershipId());
            if ($task->assignee_membership_id) {
                $this->automations->fire($task, 'assigned', (string) $task->assignee_membership_id, $this->access()->membershipId());
            }
        }
        if ($before['priority'] !== $task->priority) {
            $this->automations->fire($task, 'priority', $task->priority, $this->access()->membershipId());
        }
        ProjectActivity::log($task->project_id, $task, 'task.updated', 'Görevi güncelledi');

        return $this->respond($request, $task->fresh(), $moved);
    }

    /** Sürükle-bırak: görevi başka sütuna ya da aynı sütunda başka sıraya taşır. */
    public function move(Request $request, int $task): JsonResponse
    {
        $task = $this->loadTask($task, 'work');
        $data = $request->validate(['column_id' => ['required', 'integer'], 'before_id' => ['nullable', 'integer']]);
        $to = ProjectColumn::where('board_id', $task->board_id)->findOrFail((int) $data['column_id']);
        $from = $task->column_id;
        $error = $this->service->move($task, $to, $data['before_id'] ?? null);
        if ($error !== null) {
            return response()->json(['ok' => false, 'message' => $error], 422);
        }
        if ($from !== $to->id) {
            ProjectActivity::log($task->project_id, $task, 'task.moved', "Görevi “{$to->name}” sütununa taşıdı");
            $this->fireMoved($task->fresh(), $to);
        }

        return response()->json(['ok' => true]);
    }

    public function destroy(int $task): RedirectResponse
    {
        $task = $this->loadTask($task, 'work');
        ProjectActivity::log($task->project_id, null, 'task.deleted', "“{$task->title}” görevini sildi");
        $boardId = $task->board_id;
        $projectId = $task->project_id;
        app(TaskFiles::class)->purge([$task->id]);
        $task->delete();

        return redirect()->route('projects.boards.show', [$projectId, $boardId])->with('status', 'Görev silindi.');
    }

    public function storeSubtask(Request $request, int $task): View|RedirectResponse
    {
        $task = $this->loadTask($task, 'work');
        $data = $request->validate(['title' => ['required', 'string', 'max:200']]);
        ProjectSubtask::create(['task_id' => $task->id, 'title' => $data['title'], 'position' => (int) $task->subtasks()->max('position') + 1]);

        return $this->respond($request, $task);
    }

    public function toggleSubtask(Request $request, int $subtask): View|RedirectResponse
    {
        $sub = ProjectSubtask::findOrFail($subtask);
        $task = $this->loadTask($sub->task_id, 'work');
        $sub->update(['done_at' => $sub->done_at ? null : now()]);
        ProjectActivity::log($task->project_id, $task, 'subtask.toggled', ($sub->done_at ? 'Alt görevi tamamladı: ' : 'Alt görevi yeniden açtı: ').$sub->title);

        return $this->respond($request, $task);
    }

    public function destroySubtask(Request $request, int $subtask): View|RedirectResponse
    {
        $sub = ProjectSubtask::findOrFail($subtask);
        $task = $this->loadTask($sub->task_id, 'work');
        $sub->delete();

        return $this->respond($request, $task);
    }

    public function storeComment(Request $request, int $task): View|RedirectResponse
    {
        $task = $this->loadTask($task, 'work');
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        ProjectComment::create(['task_id' => $task->id, 'membership_id' => $this->access()->membershipId(), 'body' => $data['body']]);
        ProjectActivity::log($task->project_id, $task, 'comment.added', 'Yorum ekledi');
        $this->notifier->commented($task, $this->access()->membershipId(), (string) auth('web')->user()?->name);

        return $this->respond($request, $task);
    }

    /** Göreve dosya ekler (tür, boyut ve depolama kuralları ortak dosya servisinde denetlenir). */
    public function storeFile(Request $request, int $task): View|RedirectResponse
    {
        $task = $this->loadTask($task, 'work');
        $request->validate(['dosya' => ['required', 'file']], ['dosya.required' => 'Bir dosya seçin.', 'dosya.file' => 'Dosya yüklenemedi.']);
        try {
            $stored = app(\App\Core\Files\FileStorage::class)->store($request->file('dosya'), $task);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->respond($request, $task, (string) collect($e->errors())->flatten()->first());
        }
        ProjectActivity::log($task->project_id, $task, 'file.added', 'Dosya ekledi: '.$stored->original_name);

        return $this->respond($request, $task);
    }

    /** Yorumu yalnızca yazarı düzenler (başkasının sözü değiştirilmez). */
    public function updateComment(Request $request, int $comment): View|RedirectResponse
    {
        $c = ProjectComment::findOrFail($comment);
        $task = $this->loadTask($c->task_id, 'work');
        abort_unless($c->membership_id !== null && $c->membership_id === $this->access()->membershipId(), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $c->update(['body' => $data['body']]);
        ProjectActivity::log($task->project_id, $task, 'comment.edited', 'Yorumu düzenledi');

        return $this->respond($request, $task);
    }

    public function destroyComment(Request $request, int $comment): View|RedirectResponse
    {
        $c = ProjectComment::findOrFail($comment);
        $task = $this->loadTask($c->task_id, 'work');
        // Yorumu yalnızca yazarı ya da proje yöneticisi siler
        abort_unless($c->membership_id === $this->access()->membershipId() || $this->access()->canManage($task->project), 403);
        $c->delete();

        return $this->respond($request, $task);
    }

    private function fireMoved(ProjectTask $task, ProjectColumn $to): void
    {
        $this->automations->fire($task, 'moved', (string) $to->id, $this->access()->membershipId());
        if ($to->is_done) {
            $this->automations->fire($task, 'done', null, $this->access()->membershipId());
        }
    }

    private function respond(Request $request, ProjectTask $task, ?string $error = null): View|RedirectResponse
    {
        if ($request->ajax()) {
            return $this->panel($task, $error);
        }

        return redirect()->route('projects.boards.show', [$task->project_id, $task->board_id, 'gorev' => $task->id])->with($error ? 'error' : 'status', $error ?? 'Kaydedildi.');
    }

    private function panel(ProjectTask $task, ?string $error = null): View
    {
        $task->load(['assignee.user', 'subtasks', 'comments.author.user', 'column', 'project', 'files']);
        $gate = \Illuminate\Support\Facades\Gate::forUser(auth('web')->user());
        $deletable = $task->files->mapWithKeys(fn ($f) => [$f->id => $gate->allows('files.delete', [$f])]);
        $project = $task->project;
        $access = $this->access();

        return view('projects::tasks.panel', [
            'task' => $task,
            'project' => $project,
            'columns' => ProjectColumn::where('board_id', $task->board_id)->where('is_active', true)->orderBy('position')->get(),
            'members' => \Modules\Projects\Models\ProjectMember::where('project_id', $project->id)->with('membership.user')->get(),
            'activities' => $task->activities()->limit(30)->get(),
            'canWork' => $access->canWork($project),
            'canManage' => $access->canManage($project),
            'myId' => $access->membershipId(),
            'panelError' => $error,
            'deletableFiles' => $deletable,
        ]);
    }
}
