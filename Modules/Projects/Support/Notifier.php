<?php

namespace Modules\Projects\Support;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\CurrentOrganization;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectMember;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Models\ProjectUserPreference;
use Modules\Projects\Notifications\ProjectsNotification;

/**
 * Projects bildirimleri: kime, hangi olayda ve hangi tercihle gideceğini belirler.
 * Kural: işlemi yapana bildirim gitmez; yalnızca projeyi görebilen, etkin üyelere gider;
 * hata bildirimi yüzünden asıl işlem bozulmaz.
 */
class Notifier
{
    public function __construct(private CurrentOrganization $current) {}

    /** Göreve biri atandı: atanan kişiye. */
    public function assigned(ProjectTask $task, ?int $actorMembershipId): void
    {
        if (! $task->assignee_membership_id) {
            return;
        }
        $this->send($task->assignee_membership_id, $actorMembershipId, 'notify_assigned', $task->project_id,
            'Size bir görev atandı', "“{$task->title}” görevi size atandı.", $this->taskPath($task));
    }

    /** Göreve yorum yazıldı: sorumluya, görevi açana ve daha önce yorum yazanlara (yazar hariç). */
    public function commented(ProjectTask $task, ?int $authorMembershipId, string $authorName): void
    {
        $ids = collect([$task->assignee_membership_id, $task->created_by_membership_id])
            ->merge($task->comments()->whereNotNull('membership_id')->pluck('membership_id'))
            ->filter()->unique()->values();
        foreach ($ids as $id) {
            $this->send((int) $id, $authorMembershipId, 'notify_commented', $task->project_id,
                'Görevde yeni yorum', "{$authorName}, “{$task->title}” görevine yorum yazdı.", $this->taskPath($task));
        }
    }

    /** Kullanıcı bir projeye eklendi. */
    public function addedToProject(Project $project, int $membershipId, ?int $actorMembershipId): void
    {
        $this->send($membershipId, $actorMembershipId, 'notify_added', $project->id,
            'Bir projeye eklendiniz', "“{$project->name}” projesine eklendiniz.", '/projeler/p/'.$project->id);
    }

    /** Teslim hatırlatma özeti (komuttan): tercihe uyar, işlemi yapan kavramı yoktur. */
    public function dueDigest(int $membershipId, int $projectScopeId, string $body, string $path): void
    {
        $this->send($membershipId, null, 'notify_due', $projectScopeId, 'Görev teslim hatırlatması', $body, $path);
    }

    /** Otomasyon kuralı bildirimi: kural proje yöneticisinin açık tercihidir, bu yüzden bildirim türü tercihine bağlı değildir (e-posta tercihi yine geçerli). */
    public function rule(ProjectTask $task, int $membershipId, ?int $actorMembershipId, string $title, string $body): void
    {
        if ($membershipId > 0) {
            $this->send($membershipId, $actorMembershipId, null, $task->project_id, $title, $body, $this->taskPath($task));
        }
    }

    private function send(int $membershipId, ?int $actorMembershipId, ?string $pref, int $projectId, string $title, string $body, string $path): void
    {
        if ($actorMembershipId !== null && $membershipId === $actorMembershipId) {
            return;
        }
        try {
            $organization = $this->current->getOrFail();
            $membership = Membership::with('user')->find($membershipId);
            if (! $membership || $membership->status !== Membership::STATUS_ACTIVE || ! $membership->user) {
                return;
            }
            if (! $this->canSee($membership, $projectId)) {
                return;
            }
            $prefs = ProjectUserPreference::forMembership($membershipId);
            if ($pref !== null && ! $prefs->{$pref}) {
                return;
            }
            $membership->user->notify(new ProjectsNotification($organization, $title, $body, $path, (bool) (($organization->settings ?? [])['notification_mail'] ?? false)));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Bildirim alacak kişi projeyi görebiliyor mu (üye, yönetici ya da sistem yöneticisi)? */
    private function canSee(Membership $membership, int $projectId): bool
    {
        if (in_array($membership->role, [Membership::ROLE_OWNER, Membership::ROLE_ADMIN], true)) {
            return true;
        }

        return ProjectMember::where('project_id', $projectId)->where('membership_id', $membership->id)->exists()
            || Project::where('id', $projectId)->where('manager_membership_id', $membership->id)->exists();
    }

    private function taskPath(ProjectTask $task): string
    {
        return "/projeler/p/{$task->project_id}/pano/{$task->board_id}?gorev={$task->id}";
    }
}
