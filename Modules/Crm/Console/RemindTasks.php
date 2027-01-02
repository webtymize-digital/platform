<?php

namespace Modules\Crm\Console;

use App\Core\Tenancy\OrganizationRunner;
use Illuminate\Console\Command;
use Modules\Crm\Models\Task;
use Modules\Crm\Support\Notifier;

/**
 * Hatırlatma zamanı gelen CRM görevleri için sorumluya bildirim gönderir (her hatırlatma bir kez).
 *
 *   php artisan crm:gorev-hatirlat
 *
 * Zamanlayıcıya (scheduler) beş dakikada bir eklenmiştir.
 */
class RemindTasks extends Command
{
    protected $signature = 'crm:gorev-hatirlat';

    protected $description = 'Hatırlatma zamanı gelen CRM görevleri için sorumluya bildirim gönderir';

    public function handle(OrganizationRunner $runner, Notifier $notifier): int
    {
        $sent = 0;

        $runner->forEachActive(function () use ($notifier, &$sent) {
            // Bitiş tarihi geçen görevler (her görev için bir kez)
            Task::whereNotNull('due_at')->whereNull('overdue_notified_at')->where('due_at', '<', now())
                ->where('status', '!=', 'done')->whereNotNull('owner_membership_id')
                ->orderBy('id')->limit(500)->get()
                ->each(function (Task $task) use ($notifier, &$sent) {
                    $notifier->overdue($task);
                    $task->forceFill(['overdue_notified_at' => now()])->save();
                    $sent++;
                });

            Task::whereNotNull('remind_at')->whereNull('reminded_at')->where('remind_at', '<=', now())
                ->where('status', '!=', 'done')->whereNotNull('owner_membership_id')
                ->orderBy('id')->limit(500)->get()
                ->each(function (Task $task) use ($notifier, &$sent) {
                    $notifier->reminder($task);
                    $task->forceFill(['reminded_at' => now()])->save();
                    $sent++;
                });

            // Yayın zamanı gelen duyurular (her duyuru bir kez)
            \Modules\Crm\Models\Announcement::live()->whereNull('notified_at')->orderBy('id')->limit(50)->get()
                ->each(function (\Modules\Crm\Models\Announcement $a) use ($notifier, &$sent) {
                    $a->forceFill(['notified_at' => now()])->save();
                    $notifier->announced($a, $a->created_by_membership_id);
                    $sent++;
                });
        });

        $this->info("{$sent} hatırlatma gönderildi.");

        return self::SUCCESS;
    }
}
