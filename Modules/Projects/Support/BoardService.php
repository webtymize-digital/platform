<?php

namespace Modules\Projects\Support;

use Illuminate\Support\Facades\DB;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectBoard;
use Modules\Projects\Models\ProjectColumn;
use Modules\Projects\Models\ProjectTask;

/** Pano kurulumu, görev sıralaması ve taşıma kuralları (WIP sınırı, tamamlanma durumu). */
class BoardService
{
    public const DEFAULT_COLUMNS = [
        ['Yapılacak', false],
        ['Devam Ediyor', false],
        ['İncelemede', false],
        ['Tamamlandı', true],
    ];

    public function createBoard(Project $project, string $name, bool $default = false): ProjectBoard
    {
        $board = ProjectBoard::create([
            'project_id' => $project->id,
            'name' => $name,
            'position' => (int) ProjectBoard::where('project_id', $project->id)->max('position') + 1,
            'is_default' => $default,
        ]);
        foreach (self::DEFAULT_COLUMNS as $i => [$title, $done]) {
            ProjectColumn::create(['board_id' => $board->id, 'name' => $title, 'position' => $i + 1, 'is_done' => $done]);
        }

        return $board;
    }

    public function nextTaskPosition(int $columnId): int
    {
        return (int) ProjectTask::where('column_id', $columnId)->max('position') + 1;
    }

    /**
     * Görevi sütuna taşır. $beforeId verilirse o görevin önüne, yoksa sütunun sonuna girer.
     * Dönen değer: null = tamam, string = reddedilme nedeni (WIP sınırı).
     */
    public function move(ProjectTask $task, ProjectColumn $to, ?int $beforeId = null): ?string
    {
        if ($to->board_id !== $task->board_id) {
            return 'Görev yalnızca kendi panosundaki sütunlara taşınabilir.';
        }
        $sameColumn = $task->column_id === $to->id;
        if (! $sameColumn && $to->wip_limit !== null) {
            $count = ProjectTask::where('column_id', $to->id)->whereNull('archived_at')->count();
            if ($count >= $to->wip_limit) {
                return "“{$to->name}” sütununun sınırı ({$to->wip_limit}) dolu.";
            }
        }

        DB::transaction(function () use ($task, $to, $beforeId) {
            $ids = ProjectTask::where('column_id', $to->id)->where('id', '!=', $task->id)
                ->orderBy('position')->orderBy('id')->pluck('id')->all();
            $at = $beforeId !== null ? array_search($beforeId, $ids, true) : false;
            $at === false ? $ids[] = $task->id : array_splice($ids, $at, 0, [$task->id]);

            $task->column_id = $to->id;
            $task->completed_at = $to->is_done ? ($task->completed_at ?? now()) : null;
            $task->save();
            foreach ($ids as $i => $id) {
                ProjectTask::where('id', $id)->update(['position' => $i + 1]);
            }
        });

        return null;
    }
}
