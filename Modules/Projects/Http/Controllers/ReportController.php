<?php

namespace Modules\Projects\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Support\ProjectsAccess;

/** Raporlar: iş yükü, geciken görevler, haftalık tamamlanma ve proje ilerlemesi (yalnızca kullanıcının görebildiği projeler). */
class ReportController
{
    public function __construct(private ProjectsAccess $access) {}

    public function index(Request $request): View
    {
        $projects = $this->access->visibleProjects()->orderBy('name')->get(['id', 'name', 'color']);
        $projectId = (int) $request->query('proje', 0);
        if ($projectId && ! $projects->contains('id', $projectId)) {
            $projectId = 0;
        }
        $ids = $projectId ? [$projectId] : $projects->pluck('id')->all();
        $open = fn () => ProjectTask::whereIn('project_id', $ids)->whereNull('archived_at');

        $summary = [
            'open' => $open()->whereNull('completed_at')->count(),
            'done' => $open()->whereNotNull('completed_at')->count(),
            'overdue' => $open()->whereNull('completed_at')->whereDate('due_date', '<', today()->toDateString())->count(),
            'unassigned' => $open()->whereNull('completed_at')->whereNull('assignee_membership_id')->count(),
        ];

        // İş yükü: kişi başına açık, geciken ve son 30 günde tamamlanan görevler
        $since = now()->subDays(30);
        $workload = $open()->selectRaw(
            'assignee_membership_id as mid, '
            .'sum(case when completed_at is null then 1 else 0 end) as open_count, '
            .'sum(case when completed_at is null and due_date < ? then 1 else 0 end) as late_count, '
            .'sum(case when completed_at >= ? then 1 else 0 end) as done_30',
            [today()->toDateString(), $since->toDateTimeString()]
        )->whereNotNull('assignee_membership_id')->groupBy('assignee_membership_id')->get();
        $names = \App\Core\Memberships\Models\Membership::with('user:id,name')->whereIn('id', $workload->pluck('mid'))->get()->mapWithKeys(fn ($m) => [$m->id => $m->user->name ?? '—']);
        $workload = $workload->map(fn ($r) => ['name' => $names[$r->mid] ?? '—', 'open' => (int) $r->open_count, 'late' => (int) $r->late_count, 'done30' => (int) $r->done_30])
            ->sortByDesc('open')->values();

        // Haftalık tamamlanma (son 8 hafta)
        $start = today()->startOfWeek()->subWeeks(7);
        $weekly = collect(range(0, 7))->mapWithKeys(fn ($i) => [$start->copy()->addWeeks($i)->toDateString() => 0]);
        foreach ($open()->whereNotNull('completed_at')->where('completed_at', '>=', $start->toDateTimeString())->pluck('completed_at') as $at) {
            $key = Carbon::parse($at)->startOfWeek()->toDateString();
            if ($weekly->has($key)) {
                $weekly[$key] = $weekly[$key] + 1;
            }
        }

        $priority = $open()->whereNull('completed_at')->select('priority', DB::raw('count(*) as c'))->groupBy('priority')->pluck('c', 'priority');

        return view('projects::reports', [
            'projects' => $projects, 'projectId' => $projectId, 'summary' => $summary, 'workload' => $workload,
            'weekly' => $weekly, 'priority' => $priority, 'priorities' => Project::PRIORITY_LABELS,
            'overdue' => $open()->whereNull('completed_at')->whereDate('due_date', '<', today()->toDateString())
                ->with(['project:id,name', 'assignee.user:id,name'])->orderBy('due_date')->limit(15)->get(),
            'progress' => $projects->when($projectId, fn ($c) => $c->where('id', $projectId))->map(function ($p) {
                $total = ProjectTask::where('project_id', $p->id)->whereNull('archived_at')->count();
                $done = ProjectTask::where('project_id', $p->id)->whereNull('archived_at')->whereNotNull('completed_at')->count();

                return ['project' => $p, 'total' => $total, 'done' => $done, 'pct' => $total ? (int) round($done / $total * 100) : 0];
            })->values(),
        ]);
    }
}
