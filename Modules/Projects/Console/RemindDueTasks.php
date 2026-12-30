<?php

namespace Modules\Projects\Console;

use App\Core\Tenancy\OrganizationRunner;
use Illuminate\Console\Command;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Models\ProjectUserPreference;
use Modules\Projects\Support\Notifier;

/**
 * Teslim tarihi yaklaşan ya da geçen görevler için sorumluya günde en fazla bir özet bildirim gönderir.
 *
 *   php artisan projects:teslim-hatirlat
 *
 * Her görev için yaklaşan ve geciken hatırlatması yalnızca bir kez gönderilir (teslim tarihi değişirse yeniden).
 * Zamanlayıcıya (scheduler) günlük eklenmiştir.
 */
class RemindDueTasks extends Command
{
    protected $signature = 'projects:teslim-hatirlat';

    protected $description = 'Teslim tarihi yaklaşan ve geciken görevler için sorumluya özet bildirim gönderir';

    public function handle(OrganizationRunner $runner, Notifier $notifier): int
    {
        $sent = 0;

        $runner->forEachActive(function () use ($notifier, &$sent) {
            $tasks = ProjectTask::with('project:id,name')
                ->whereNull('archived_at')->whereNull('completed_at')
                ->whereNotNull('assignee_membership_id')->whereNotNull('due_date')
                ->whereDate('due_date', '<=', today()->addDays(14)->toDateString())
                ->where(fn ($q) => $q->whereNull('due_reminded_at')->orWhereNull('overdue_reminded_at'))
                ->get()->groupBy('assignee_membership_id');

            foreach ($tasks as $membershipId => $list) {
                $days = ProjectUserPreference::forMembership((int) $membershipId)->due_days;
                $soon = $list->filter(fn ($t) => $t->due_date->gte(today()) && $t->due_date->lte(today()->addDays($days)) && $t->due_reminded_at === null);
                $late = $list->filter(fn ($t) => $t->due_date->lt(today()) && $t->overdue_reminded_at === null);
                if ($soon->isEmpty() && $late->isEmpty()) {
                    continue;
                }

                $parts = [];
                if ($soon->isNotEmpty()) {
                    $parts[] = $soon->count().' görevin teslimi yaklaşıyor ('.$soon->take(3)->pluck('title')->map(fn ($t) => '“'.mb_strimwidth($t, 0, 40, '…').'”')->implode(', ').($soon->count() > 3 ? ' ve diğerleri' : '').')';
                }
                if ($late->isNotEmpty()) {
                    $parts[] = $late->count().' görevin teslim tarihi geçti';
                }
                $notifier->dueDigest((int) $membershipId, (int) $list->first()->project_id, implode('; ', $parts).'.', '/projeler/gorevlerim');
                $sent++;

                ProjectTask::whereIn('id', $soon->pluck('id'))->update(['due_reminded_at' => now()]);
                ProjectTask::whereIn('id', $late->pluck('id'))->update(['overdue_reminded_at' => now()]);
            }
        });

        $this->info("{$sent} özet bildirim gönderildi.");

        return self::SUCCESS;
    }
}
