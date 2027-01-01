<?php

namespace Modules\Projects\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Memberships\Models\Membership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Projects\Http\Controllers\Concerns\LoadsProjects;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectActivity;
use Modules\Projects\Models\ProjectMember;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Support\BoardService;

/** Projeler: liste, oluşturma, düzenleme, arşiv, silme ve proje üyeleri. */
class ProjectController
{
    use LoadsProjects;

    public function __construct(private AuditLogger $audit, private BoardService $boards) {}

    public function index(Request $request): View
    {
        $archived = $request->query('arsiv') === '1';
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('durum', '');

        $query = $this->access()->visibleProjects($archived)->with('manager.user');
        if ($q !== '') {
            $query->where('name', 'ilike', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%');
        }
        if (isset(Project::STATUS_LABELS[$status])) {
            $query->where('status', $status);
        }
        $projects = $query->orderBy('name')->get();

        $counts = ProjectTask::whereIn('project_id', $projects->pluck('id'))->whereNull('archived_at')
            ->selectRaw('project_id, count(*) as total, count(completed_at) as done')->groupBy('project_id')->get()->keyBy('project_id');

        return view('projects::projects.index', compact('projects', 'counts', 'archived', 'q', 'status'));
    }

    public function create(): View
    {
        abort_unless($this->access()->canCreateProject(), 403);

        return view('projects::projects.form', ['project' => new Project(['status' => 'planning', 'priority' => 'normal', 'color' => Project::COLORS[0]]), 'managers' => $this->access()->assignableMemberships()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access()->canCreateProject(), 403);
        $data = $this->validated($request);
        $mid = $this->access()->membershipId();
        $data['manager_membership_id'] ??= $mid;

        $project = DB::transaction(function () use ($data, $mid) {
            $project = Project::create($data + ['created_by_membership_id' => $mid]);
            ProjectMember::create(['project_id' => $project->id, 'membership_id' => $data['manager_membership_id'], 'role' => 'manager']);
            $this->boards->createBoard($project, 'Ana Pano', true);

            return $project;
        });

        ProjectActivity::log($project, null, 'project.created', 'Projeyi oluşturdu');
        $this->audit->tenant('projects.project.created', "Proje oluşturuldu: {$project->name}", $project);

        return redirect()->route('projects.projects.show', $project->id)->with('status', 'Proje oluşturuldu.');
    }

    /** Proje kartına tıklayınca doğrudan varsayılan panoyu açar; panosu yoksa proje özetine düşer. */
    public function open(int $project): RedirectResponse
    {
        $project = $this->loadProject($project);
        $board = $project->boards()->where('is_default', true)->first() ?? $project->boards()->first();

        return $board
            ? redirect()->route('projects.boards.show', [$project->id, $board->id])
            : redirect()->route('projects.projects.show', $project->id);
    }

    public function show(int $project): View
    {
        $project = $this->loadProject($project);
        $access = $this->access();
        $tasks = ProjectTask::where('project_id', $project->id)->whereNull('archived_at')->with('column:id,name,is_done')->get();
        $open = $tasks->whereNull('completed_at');

        $stats = [
            'total' => $tasks->count(),
            'done' => $tasks->whereNotNull('completed_at')->count(),
            'open' => $open->count(),
            'overdue' => $open->filter(fn ($t) => $t->isOverdue())->count(),
            'unassigned' => $open->whereNull('assignee_membership_id')->count(),
        ];
        $stats['percent'] = $stats['total'] ? (int) round($stats['done'] / $stats['total'] * 100) : 0;

        return view('projects::projects.show', [
            'project' => $project->load(['manager.user', 'members.membership.user', 'boards']),
            'stats' => $stats,
            'activities' => $project->activities()->limit(15)->get(),
            'canManage' => $access->canManage($project),
        ]);
    }

    public function edit(int $project): View
    {
        $project = $this->loadProject($project, 'manage');
        $access = $this->access();
        $project->load(['boards.columns', 'members.membership.user']);
        $open = ProjectTask::where('project_id', $project->id)->whereNull('archived_at')->whereNull('completed_at');

        return view('projects::projects.form', [
            'project' => $project,
            'managers' => $access->assignableMemberships(),
            'candidates' => $access->assignableMemberships()->whereNotIn('id', $project->members->pluck('membership_id')),
            'byAssignee' => (clone $open)->selectRaw('assignee_membership_id, count(*) as c')->groupBy('assignee_membership_id')->pluck('c', 'assignee_membership_id'),
            'taskCounts' => ProjectTask::where('project_id', $project->id)->selectRaw('column_id, count(*) as c')->groupBy('column_id')->pluck('c', 'column_id'),
        ]);
    }

    public function update(Request $request, int $project): RedirectResponse
    {
        $project = $this->loadProject($project, 'manage');
        $data = $this->validated($request);
        $old = $project->manager_membership_id;
        $project->update($data);
        if ($project->manager_membership_id && $project->manager_membership_id !== $old) {
            ProjectMember::updateOrCreate(['project_id' => $project->id, 'membership_id' => $project->manager_membership_id], ['role' => 'manager']);
        }
        ProjectActivity::log($project, null, 'project.updated', 'Proje bilgilerini güncelledi');

        return redirect()->route('projects.projects.show', $project->id)->with('status', 'Proje güncellendi.');
    }

    public function archive(int $project): RedirectResponse
    {
        $project = $this->loadProject($project, 'manage');
        $project->update(['archived_at' => now()]);
        ProjectActivity::log($project, null, 'project.archived', 'Projeyi arşivledi');
        $this->audit->tenant('projects.project.archived', "Proje arşivlendi: {$project->name}", $project);

        return redirect()->route('projects.projects.index')->with('status', 'Proje arşive taşındı.');
    }

    public function restore(int $project): RedirectResponse
    {
        $project = $this->loadProject($project, 'manage');
        $project->update(['archived_at' => null]);
        ProjectActivity::log($project, null, 'project.restored', 'Projeyi arşivden çıkardı');

        return redirect()->route('projects.projects.show', $project->id)->with('status', 'Proje arşivden çıkarıldı.');
    }

    public function destroy(int $project): RedirectResponse
    {
        $project = $this->loadProject($project, 'manage');
        $name = $project->name;
        $this->audit->tenant('projects.project.deleted', "Proje silindi: {$name}", $project);
        app(\Modules\Projects\Support\TaskFiles::class)->purge($project->tasks()->pluck('id')->all());
        $project->delete();

        return redirect()->route('projects.projects.index')->with('status', "“{$name}” projesi ve tüm görevleri silindi.");
    }

    public function addMember(Request $request, int $project): RedirectResponse
    {
        $project = $this->loadProject($project, 'manage');
        $data = $request->validate([
            'membership_id' => ['required', 'integer'],
            'role' => ['required', Rule::in(array_keys(ProjectMember::ROLE_LABELS))],
        ]);
        $target = $this->access()->assignableMemberships()->firstWhere('id', (int) $data['membership_id']);
        abort_if($target === null, 422, 'Bu kullanıcının Projects erişimi yok.');

        $member = ProjectMember::updateOrCreate(['project_id' => $project->id, 'membership_id' => $target->id], ['role' => $data['role']]);
        ProjectActivity::log($project, null, 'member.added', "{$target->user->name} projeye eklendi");
        if ($member->wasRecentlyCreated) {
            app(\Modules\Projects\Support\Notifier::class)->addedToProject($project, $target->id, $this->access()->membershipId());
        }

        return redirect()->route('projects.projects.edit', $project->id)->with('status', 'Üye eklendi.');
    }

    public function updateMember(Request $request, int $project, int $member): RedirectResponse
    {
        $project = $this->loadProject($project, 'manage');
        $row = ProjectMember::where('project_id', $project->id)->findOrFail($member);
        $data = $request->validate(['role' => ['required', Rule::in(array_keys(ProjectMember::ROLE_LABELS))]]);
        $this->guardLastManager($project, $row, $data['role']);
        $row->update($data);

        return back()->with('status', 'Üye rolü güncellendi.');
    }

    public function removeMember(int $project, int $member): RedirectResponse
    {
        $project = $this->loadProject($project, 'manage');
        $row = ProjectMember::where('project_id', $project->id)->findOrFail($member);
        $this->guardLastManager($project, $row, null);
        // Üyenin görevleri silinmez; atama boşalır
        ProjectTask::where('project_id', $project->id)->where('assignee_membership_id', $row->membership_id)->update(['assignee_membership_id' => null]);
        $row->delete();
        ProjectActivity::log($project, null, 'member.removed', 'Bir üye projeden çıkarıldı');

        return back()->with('status', 'Üye projeden çıkarıldı.');
    }

    private function guardLastManager(Project $project, ProjectMember $row, ?string $newRole): void
    {
        if ($row->role === 'manager' && $newRole !== 'manager') {
            $others = ProjectMember::where('project_id', $project->id)->where('role', 'manager')->where('id', '!=', $row->id)->count();
            abort_if($others === 0, 422, 'Projede en az bir proje yöneticisi kalmalı.');
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(array_keys(Project::STATUS_LABELS))],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'manager_membership_id' => ['nullable', 'integer'],
        ]);
        if (! empty($data['manager_membership_id'])) {
            abort_unless($this->access()->assignableMemberships()->contains('id', (int) $data['manager_membership_id']), 422, 'Proje yöneticisi geçersiz.');
        } else {
            $data['manager_membership_id'] = null;
        }

        return $data;
    }
}
