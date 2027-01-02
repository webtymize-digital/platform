<?php

namespace Modules\Crm\Support;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Model;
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

    /** Göreve ait bitiş tarihi geçti (komuttan). */
    public function overdue(Task $task): void
    {
        if (! $task->owner_membership_id) {
            return;
        }
        $this->send($task->owner_membership_id, null, 'notify_task_overdue',
            'CRM görevi gecikti', "“{$task->title}” görevinin bitiş tarihi geçti.", '/crm/gorevler/'.$task->id);
    }

    /** Bir kayıt (şirket, kişi, potansiyel, fırsat) kullanıcıya atandı. */
    public function recordAssigned(string $type, Model $record, ?int $ownerId, ?int $actorMembershipId): void
    {
        if (! $ownerId || ! Related::valid($type)) {
            return;
        }
        $this->send($ownerId, $actorMembershipId, 'notify_record_assigned',
            'Size bir kayıt atandı', Related::label($type).': '.Related::name($type, $record).' size atandı.', $this->recordPath($type, $record->id));
    }

    /** Önemli değişiklik (ör. fırsat aşaması): kaydın sorumlusuna, değişikliği yapana gitmez. */
    public function recordChanged(string $type, Model $record, ?int $ownerId, ?int $actorMembershipId, string $what): void
    {
        if (! $ownerId || ! Related::valid($type)) {
            return;
        }
        $this->send($ownerId, $actorMembershipId, 'notify_record_change',
            'Kayıtta değişiklik', Related::label($type).': '.Related::name($type, $record).' — '.$what, $this->recordPath($type, $record->id));
    }

    /** Yeni duyuru: bütün CRM kullanıcılarına (yayınlayan hariç); uygulama içi her zaman, e-posta kişinin tercihine göre. */
    public function announced(\Modules\Crm\Models\Announcement $a, ?int $actorMembershipId): int
    {
        $sent = 0;
        foreach (app(CrmAccess::class)->assignableMemberships() as $m) {
            if ($m->id === $actorMembershipId) {
                continue;
            }
            $this->send($m->id, $actorMembershipId, null, 'Yeni duyuru', $a->title, '/crm/duyurular/'.$a->id);
            $sent++;
        }

        return $sent;
    }

    private function recordPath(string $type, int $id): string
    {
        return '/crm/'.['company' => 'sirketler', 'contact' => 'kisiler', 'lead' => 'potansiyeller', 'opportunity' => 'firsatlar'][$type].'/'.$id;
    }

    private function send(int $membershipId, ?int $actorMembershipId, ?string $pref, string $title, string $body, string $path): void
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
            if ($pref !== null && ! $prefs->{$pref}) {
                return;
            }
            $membership->user->notify(new CrmNotification($organization, $title, $body, $path, (bool) $prefs->notify_mail));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
