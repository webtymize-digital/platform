<?php

namespace Modules\Projects\Http\Controllers\Concerns;

use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectBoard;
use Modules\Projects\Models\ProjectColumn;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Support\ProjectsAccess;

/** Kayıtları firma kapsamında bulur ve erişimi sunucu tarafında doğrular (yetkisiz ya da başka firmanın kaydı 404/403). */
trait LoadsProjects
{
    protected function access(): ProjectsAccess
    {
        return app(ProjectsAccess::class);
    }

    protected function loadProject(int $id, string $need = 'view'): Project
    {
        $project = Project::findOrFail($id);
        $access = $this->access();
        abort_unless($access->canView($project), 404);
        if ($need === 'work') {
            abort_unless($access->canWork($project), 403);
        } elseif ($need === 'manage') {
            abort_unless($access->canManage($project), 403);
        }

        return $project;
    }

    protected function loadBoard(int $id, string $need = 'view'): ProjectBoard
    {
        $board = ProjectBoard::findOrFail($id);
        $this->loadProject($board->project_id, $need);

        return $board;
    }

    protected function loadColumn(int $id, string $need = 'manage'): ProjectColumn
    {
        $column = ProjectColumn::findOrFail($id);
        $this->loadBoard($column->board_id, $need);

        return $column;
    }

    protected function loadTask(int $id, string $need = 'view'): ProjectTask
    {
        $task = ProjectTask::findOrFail($id);
        $this->loadProject($task->project_id, $need);

        return $task;
    }
}
