<?php

namespace Modules\Projects\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Projects\Http\Controllers\Concerns\LoadsProjects;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectActivity;
use Modules\Projects\Models\ProjectAutomation;
use Modules\Projects\Models\ProjectColumn;
use Modules\Projects\Models\ProjectMember;

/** Proje otomasyon kuralları: yalnızca proje yöneticisi (ya da sistem yöneticisi) tanımlar. */
class AutomationController
{
    use LoadsProjects;

    public function index(int $project): View
    {
        $project = $this->loadProject($project, 'manage');

        return view('projects::automations', [
            'project' => $project,
            'rules' => ProjectAutomation::where('project_id', $project->id)->orderBy('id')->get(),
            'columns' => $this->columns($project),
            'members' => ProjectMember::where('project_id', $project->id)->with('membership.user')->get(),
            'triggers' => ProjectAutomation::TRIGGERS, 'actions' => ProjectAutomation::ACTIONS, 'priorities' => Project::PRIORITY_LABELS,
        ]);
    }

    public function store(Request $request, int $project): RedirectResponse
    {
        $project = $this->loadProject($project, 'manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trigger' => ['required', Rule::in(array_keys(ProjectAutomation::TRIGGERS))],
            'action' => ['required', Rule::in(array_keys(ProjectAutomation::ACTIONS))],
            'trigger_column' => ['nullable', 'integer'],
            'trigger_priority' => ['nullable', Rule::in(array_keys(Project::PRIORITY_LABELS))],
            'action_member' => ['nullable', 'integer'],
            'action_priority' => ['nullable', Rule::in(array_keys(Project::PRIORITY_LABELS))],
            'action_label' => ['nullable', 'string', 'max:40'],
        ]);
        if (ProjectAutomation::where('project_id', $project->id)->count() >= ProjectAutomation::MAX_PER_PROJECT) {
            return back()->withErrors(['name' => 'Bir projede en fazla '.ProjectAutomation::MAX_PER_PROJECT.' kural olabilir.']);
        }

        $triggerValue = match ($data['trigger']) {
            'moved' => $this->requireColumn($project, $data['trigger_column'] ?? null),
            'priority' => $data['trigger_priority'] ?? $this->fail('trigger_priority', 'Bir öncelik seçin.'),
            default => null,
        };
        $actionValue = match ($data['action']) {
            'notify_member', 'assign' => $this->requireMember($project, $data['action_member'] ?? null),
            'set_priority' => $data['action_priority'] ?? $this->fail('action_priority', 'Bir öncelik seçin.'),
            'add_label' => trim((string) ($data['action_label'] ?? '')) ?: $this->fail('action_label', 'Bir etiket yazın.'),
            default => null,
        };

        $rule = ProjectAutomation::create([
            'project_id' => $project->id, 'name' => $data['name'], 'trigger' => $data['trigger'], 'trigger_value' => $triggerValue,
            'action' => $data['action'], 'action_value' => $actionValue, 'created_by_membership_id' => $this->access()->membershipId(),
        ]);
        ProjectActivity::log($project, null, 'automation.created', "“{$rule->name}” otomasyonunu ekledi");

        return back()->with('status', 'Kural eklendi.');
    }

    public function toggle(int $project, int $rule): RedirectResponse
    {
        $project = $this->loadProject($project, 'manage');
        $row = ProjectAutomation::where('project_id', $project->id)->findOrFail($rule);
        $row->update(['is_active' => ! $row->is_active]);

        return back()->with('status', $row->is_active ? 'Kural açıldı.' : 'Kural kapatıldı.');
    }

    public function destroy(int $project, int $rule): RedirectResponse
    {
        $project = $this->loadProject($project, 'manage');
        $row = ProjectAutomation::where('project_id', $project->id)->findOrFail($rule);
        ProjectActivity::log($project, null, 'automation.deleted', "“{$row->name}” otomasyonunu sildi");
        $row->delete();

        return back()->with('status', 'Kural silindi.');
    }

    private function columns(Project $project)
    {
        return ProjectColumn::whereIn('board_id', $project->boards()->pluck('id'))->where('is_active', true)->orderBy('board_id')->orderBy('position')->get();
    }

    private function requireColumn(Project $project, mixed $id): string
    {
        $ok = $id && $this->columns($project)->contains('id', (int) $id);

        return $ok ? (string) (int) $id : $this->fail('trigger_column', 'Bu projeye ait bir sütun seçin.');
    }

    private function requireMember(Project $project, mixed $id): string
    {
        $ok = $id && ProjectMember::where('project_id', $project->id)->where('membership_id', (int) $id)->exists();

        return $ok ? (string) (int) $id : $this->fail('action_member', 'Bu projenin bir üyesini seçin.');
    }

    private function fail(string $field, string $message): never
    {
        throw \Illuminate\Validation\ValidationException::withMessages([$field => $message]);
    }
}
