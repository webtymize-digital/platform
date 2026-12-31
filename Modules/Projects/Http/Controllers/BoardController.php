<?php

namespace Modules\Projects\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Projects\Http\Controllers\Concerns\LoadsProjects;
use Modules\Projects\Models\ProjectActivity;
use Modules\Projects\Models\ProjectBoard;
use Modules\Projects\Models\ProjectColumn;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Support\BoardService;

/** Kanban panosu ve sütunları. */
class BoardController
{
    use LoadsProjects;

    public function __construct(private BoardService $service) {}

    public function show(Request $request, int $project, int $board): View
    {
        $project = $this->loadProject($project);
        $board = ProjectBoard::where('project_id', $project->id)->findOrFail($board);
        $access = $this->access();

        $columns = $board->columns()->where('is_active', true)->get();
        $tasks = ProjectTask::where('board_id', $board->id)->whereNull('archived_at')
            ->with(['assignee.user', 'subtasks:id,task_id,done_at'])->withCount('comments')
            ->orderBy('position')->orderBy('id')->get();

        // Filtre: yalnızca bana atananlar / metin araması
        $onlyMine = $request->query('benim') === '1';
        $q = trim((string) $request->query('q', ''));
        if ($onlyMine) {
            $tasks = $tasks->where('assignee_membership_id', $access->membershipId());
        }
        if ($q !== '') {
            $tasks = $tasks->filter(fn ($t) => mb_stripos($t->title, $q) !== false);
        }

        return view('projects::boards.show', [
            'project' => $project,
            'board' => $board,
            'boards' => $project->boards()->whereNull('archived_at')->get(),
            'columns' => $columns,
            'tasksByColumn' => $tasks->groupBy('column_id'),
            'canWork' => $access->canWork($project),
            'canManage' => $access->canManage($project),
            'onlyMine' => $onlyMine,
            'q' => $q,
            'openTask' => (int) $request->query('gorev', 0),
        ]);
    }

    public function store(Request $request, int $project): RedirectResponse
    {
        $project = $this->loadProject($project, 'manage');
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $board = $this->service->createBoard($project, $data['name']);
        ProjectActivity::log($project, null, 'board.created', "“{$board->name}” panosunu ekledi");

        return redirect()->route('projects.boards.show', [$project->id, $board->id])->with('status', 'Pano eklendi.');
    }

    public function update(Request $request, int $board): RedirectResponse
    {
        $board = $this->loadBoard($board, 'manage');
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'use_swimlanes' => ['nullable', 'boolean']]);
        $board->update(['name' => $data['name'], 'use_swimlanes' => (bool) ($data['use_swimlanes'] ?? false)]);

        return back()->with('status', 'Pano güncellendi.');
    }

    public function destroy(int $board): RedirectResponse
    {
        $board = $this->loadBoard($board, 'manage');
        abort_if(ProjectBoard::where('project_id', $board->project_id)->count() <= 1, 422, 'Projenin en az bir panosu olmalı.');
        $projectId = $board->project_id;
        $board->delete();

        $next = ProjectBoard::where('project_id', $projectId)->orderBy('position')->first();

        return redirect()->route('projects.boards.show', [$projectId, $next->id])->with('status', 'Pano silindi.');
    }

    public function storeColumn(Request $request, int $board): RedirectResponse
    {
        $board = $this->loadBoard($board, 'manage');
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'wip_limit' => ['nullable', 'integer', 'min:1', 'max:999']]);
        ProjectColumn::create([
            'board_id' => $board->id, 'name' => $data['name'], 'wip_limit' => $data['wip_limit'] ?? null,
            'position' => (int) ProjectColumn::where('board_id', $board->id)->max('position') + 1,
        ]);

        return back()->with('status', 'Sütun eklendi.');
    }

    public function updateColumn(Request $request, int $column): RedirectResponse
    {
        $column = $this->loadColumn($column);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'wip_limit' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);
        // "Tamamlandı" işareti (is_done) arayüzden değiştirilmez; sütun adı/sınırı kaydedilirken korunur.
        $column->update(['name' => $data['name'], 'wip_limit' => $data['wip_limit'] ?? null]);

        return back()->with('status', 'Sütun güncellendi.');
    }

    /** Sütunu sola ya da sağa kaydırır. */
    public function shiftColumn(Request $request, int $column): RedirectResponse
    {
        $column = $this->loadColumn($column);
        $dir = $request->validate(['dir' => ['required', 'in:left,right']])['dir'];
        $ids = ProjectColumn::where('board_id', $column->board_id)->orderBy('position')->orderBy('id')->pluck('id')->all();
        $i = array_search($column->id, $ids, true);
        $j = $dir === 'left' ? $i - 1 : $i + 1;
        if (isset($ids[$j])) {
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $n => $id) {
                ProjectColumn::where('id', $id)->update(['position' => $n + 1]);
            }
        }

        return back();
    }

    /** Sütunu siler; içindeki görevler hedef sütuna taşınır (görev kaybı olmaz). */
    public function destroyColumn(Request $request, int $column): RedirectResponse
    {
        $column = $this->loadColumn($column);
        $count = ProjectTask::where('column_id', $column->id)->count();
        abort_if(ProjectColumn::where('board_id', $column->board_id)->count() <= 1, 422, 'Panoda en az bir sütun kalmalı.');

        DB::transaction(function () use ($request, $column, $count) {
            if ($count > 0) {
                $target = ProjectColumn::where('board_id', $column->board_id)->findOrFail((int) $request->validate(['move_to' => ['required', 'integer']])['move_to']);
                abort_if($target->id === $column->id, 422, 'Hedef sütun farklı olmalı.');
                $pos = $this->service->nextTaskPosition($target->id);
                foreach (ProjectTask::where('column_id', $column->id)->orderBy('position')->get() as $t) {
                    $t->update(['column_id' => $target->id, 'position' => $pos++, 'completed_at' => $target->is_done ? ($t->completed_at ?? now()) : null]);
                }
            }
            $column->delete();
        });

        return back()->with('status', 'Sütun silindi.');
    }
}
