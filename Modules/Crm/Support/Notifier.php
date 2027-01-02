<?php

namespace Modules\Crm\Support;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\CurrentOrganization;
use Modules\Crm\Models\Task;
use Modules\Crm\Models\UserPreference;
use Modules\Crm\Notifications\CrmNotification;

/**
 * CRM bildirimleri: kime gideceğini ve tercihe uyup uymadığını belirler.
 * Kural: işlemi yapana bildirim gitmez; yalnızca etkin üyelere gider; hata bildirimi yüzünden asıl işlem bozulmaz.
 */
class Notifier
{
    public function __construct(private CurrentOrganization $current) {}

    /** Göreve biri atandı: atanan kişiye. */
    public function assigned(Task $task, ?int $actorMembershipId): void
    {
        if (! $task->owner_membership_id) {
            return;
        }
        $this->send($task->owner_membership_id, $actorMembershipId, 'notify_task_assigned',
            'Size bir CRM görevi atandı', "“{$task->title}” görevi size atandı.", '/crm/gorevler/'.$task->id);
    }

    /** Görev hatırlatması (komuttan): tercihe uyar. */
    public function reminder(Task $task): void
    {
        if (! $task->owner_membership_id) {
            return;
        }
        $when = $task->due_at ? ' Bitiş: '.$task->due_at->timezone('Europe/Istanbul')->format('d.m.Y H:i').'.' : '';
        $this->send($task->owner_membership_id, null, 'notify_task_reminder',
            'CRM görev hatırlatması', "“{$task->title}” görevi için hatırlatma.".$when, '/crm/gorevler/'.$task->id);
    }

    private function send(int $membershipId, ?int $actorMembershipId, string $pref, string $title, string $body, string $path): void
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
            $prefs = UserPreference::forMembership($membershipId);
            if (! $prefs->{$pref}) {
                return;
            }
            $membership->user->notify(new CrmNotification($organization, $title, $body, $path, (bool) $prefs->notify_mail));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
