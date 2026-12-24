<?php

namespace Modules\Hrm\Console;

use App\Core\Memberships\Models\Membership;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Tenancy\OrganizationRunner;
use App\Models\User;
use Illuminate\Console\Command;
use Modules\Hrm\Models\HrmSavedReport;
use Modules\Hrm\Notifications\ReportReady;
use Modules\Hrm\Support\HrmSettings;

/**
 * Zamanlanmış kayıtlı raporlar için alıcılara "rapor hazır" bildirimi gönderir (haftalık: pazartesi, aylık: ayın 1'i; günde en çok bir kez).
 *
 *   php artisan hrm:rapor-gonder
 *
 * Zamanlayıcıya (scheduler) günlük eklenmelidir. Bildirimde veri yoktur, yalnızca bağlantı: rapor, açan kişinin yetki ve kapsamıyla hesaplanır.
 * Artık HRM erişimi olmayan alıcılar sessizce atlanır.
 */
class SendReports extends Command
{
    protected $signature = 'hrm:rapor-gonder';

    protected $description = 'Zamanlanmış raporlar için alıcılara bildirim gönderir';

    public function handle(OrganizationRunner $runner): int
    {
        $sent = 0;

        $runner->forEachActive(function ($organization) use (&$sent) {
            $settings = app(HrmSettings::class);
            if (! $settings->moduleEnabled('rapor') || ! $settings->featureEnabled('rapor', 'otomatik_gonderim') || ! $settings->featureEnabled('rapor', 'ozel_rapor')) {
                return;
            }
            $mail = $settings->featureEnabled('bildirim', 'eposta');

            $due = collect();
            if (today()->isMonday()) {
                $due = $due->merge(HrmSavedReport::where('schedule', 'weekly')->get());
            }
            if (today()->day === 1) {
                $due = $due->merge(HrmSavedReport::where('schedule', 'monthly')->get());
            }

            $allowed = Membership::where('status', Membership::STATUS_ACTIVE)->whereIn('id', ProductAccess::where('product_key', 'hrm')->select('membership_id'))->pluck('user_id')->all();

            foreach ($due as $report) {
                if ($report->last_sent_at && $report->last_sent_at->isToday()) {
                    continue;
                }
                $ids = array_values(array_intersect($report->recipient_user_ids ?? [], $allowed));
                foreach (User::whereIn('id', $ids)->get() as $user) {
                    try {
                        $user->notify(new ReportReady($organization, $report->name, $report->id, $mail));
                        $sent++;
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
                $report->update(['last_sent_at' => now()]);
            }
        });

        $this->info("{$sent} bildirim gönderildi.");

        return self::SUCCESS;
    }
}
