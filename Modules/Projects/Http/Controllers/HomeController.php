<?php

namespace Modules\Projects\Http\Controllers;

use Illuminate\View\View;
use Modules\Projects\Models\ProjectActivity;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Models\ProjectUserPreference;
use Modules\Projects\Support\Info;
use Modules\Projects\Support\ProjectsAccess;

class HomeController
{
    public function __construct(private ProjectsAccess $access) {}

    /** Kullanıcının kendi paneli: görevleri, geciken işleri ve son hareketler. */
    public function home(): View
    {
        $projectIds = $this->access->visibleProjects()->pluck('id');
        $mid = $this->access->membershipId();

        $mine = ProjectTask::with(['project:id,name,color', 'column:id,name'])
            ->whereNull('archived_at')->whereNull('completed_at')
            ->where('assignee_membership_id', $mid)->whereIn('project_id', $projectIds)
            ->orderByRaw('due_date is null')->orderBy('due_date')->limit(8)->get();

        $prefs = ProjectUserPreference::forMembership((int) $mid);
        $soon = ProjectTask::with(['project:id,name,color', 'column:id,name'])
            ->whereNull('archived_at')->whereNull('completed_at')->whereIn('project_id', $projectIds)
            ->whereBetween('due_date', [today()->toDateString(), today()->addDays(7)->toDateString()])
            ->orderBy('due_date')->limit(8)->get();
        $progress = $this->access->visibleProjects()
            ->withCount([
                'tasks as total_count' => fn ($q) => $q->whereNull('archived_at'),
                'tasks as done_count' => fn ($q) => $q->whereNull('archived_at')->whereNotNull('completed_at'),
            ])->orderByDesc('id')->limit(8)->get();

        return view('projects::home', [
            'prefs' => $prefs, 'soon' => $soon, 'progress' => $progress,
            'projects' => $this->access->visibleProjects()->latest('id')->limit(6)->get(),
            'mine' => $mine,
            'stats' => [
                'projects' => $projectIds->count(),
                'open' => ProjectTask::whereIn('project_id', $projectIds)->whereNull('archived_at')->whereNull('completed_at')->count(),
                'mine' => ProjectTask::whereIn('project_id', $projectIds)->whereNull('archived_at')->whereNull('completed_at')->where('assignee_membership_id', $mid)->count(),
                'overdue' => ProjectTask::whereIn('project_id', $projectIds)->whereNull('archived_at')->whereNull('completed_at')->whereDate('due_date', '<', today())->count(),
            ],
            'activities' => ProjectActivity::whereIn('project_id', $projectIds)->latest('id')->limit(10)->get(),
        ]);
    }

    /** Bana atanan açık görevlerin tam listesi. */
    public function mine(): View
    {
        $projectIds = $this->access->visibleProjects()->pluck('id');
        $tasks = ProjectTask::with(['project:id,name,color', 'column:id,name,is_done'])
            ->whereNull('archived_at')->where('assignee_membership_id', $this->access->membershipId())
            ->whereIn('project_id', $projectIds)
            ->orderByRaw('completed_at is not null')->orderByRaw('due_date is null')->orderBy('due_date')->limit(300)->get();

        return view('projects::mine', ['tasks' => $tasks]);
    }

    public function about(): View
    {
        return view('projects::about', ['version' => Info::VERSION]);
    }
}
