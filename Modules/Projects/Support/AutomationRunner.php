<?php

namespace Modules\Projects\Support;

use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectActivity;
use Modules\Projects\Models\ProjectAutomation;
use Modules\Projects\Models\ProjectMember;
use Modules\Projects\Models\ProjectTask;

/**
 * Otomasyon kurallarını çalıştırır. Güvenlik: kurallar yalnızca kendi projesinin görevinde çalışır;
 * kuralın kendi eylemleri yeni bir olay tetiklemez (sonsuz döngü olmaz); hata asıl işlemi bozmaz.
 */
class AutomationRunner
{
    public function __construct(private Notifier $notifier) {}

    /** $event: moved (değer: sütun id) | done | priority (değer: öncelik) | assigned */
    public function fire(ProjectTask $task, string $event, ?string $value = null, ?int $actorMembershipId = null): void
    {
        try {
            $rules = ProjectAutomation::where('project_id', $task->project_id)->where('is_active', true)->where('trigger', $event)->orderBy('id')->get()
                ->filter(fn ($r) => $r->trigger_value === null || (string) $r->trigger_value === (string) $value);

            foreach ($rules as $rule) {
                $this->apply($rule, $task->fresh(), $actorMembershipId);
                ProjectActivity::log($task->project_id, $task, 'automation.ran', "“{$rule->name}” otomasyonu çalıştı");
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function apply(ProjectAutomation $rule, ProjectTask $task, ?int $actor): void
    {
        $title = 'Otomasyon: '.$rule->name;
        $body = "“{$task->title}” görevi için “{$rule->name}” kuralı çalıştı.";

        switch ($rule->action) {
            case 'notify_manager':
                $this->notifier->rule($task, (int) Project::whereKey($task->project_id)->value('manager_membership_id'), $actor, $title, $body);
                break;
            case 'notify_assignee':
                $this->notifier->rule($task, (int) $task->assignee_membership_id, $actor, $title, $body);
                break;
            case 'notify_member':
                $this->notifier->rule($task, (int) $rule->action_value, $actor, $title, $body);
                break;
            case 'set_priority':
                if (array_key_exists((string) $rule->action_value, Project::PRIORITY_LABELS)) {
                    $task->update(['priority' => $rule->action_value]);
                }
                break;
            case 'assign':
                if ($rule->action_value && ProjectMember::where('project_id', $task->project_id)->where('membership_id', (int) $rule->action_value)->exists()) {
                    $task->update(['assignee_membership_id' => (int) $rule->action_value]);
                    $this->notifier->assigned($task, $actor);
                }
                break;
            case 'add_label':
                $labels = collect($task->labels ?? [])->push((string) $rule->action_value)->filter()->unique()->take(10)->values()->all();
                $task->update(['labels' => $labels]);
                break;
        }
    }
}
