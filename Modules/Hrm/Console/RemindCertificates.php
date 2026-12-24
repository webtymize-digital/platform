<?php

namespace Modules\Hrm\Console;

use App\Core\Tenancy\OrganizationRunner;
use App\Models\User;
use Illuminate\Console\Command;
use Modules\Hrm\Models\HrmCertificate;
use Modules\Hrm\Notifications\CertificateExpiring;
use Modules\Hrm\Support\HrmSettings;

/**
 * Süresi yaklaşan sertifikalar için (ayarlardaki gün sayısı kadar önce) bir kez hatırlatma gönderir.
 *
 *   php artisan hrm:sertifika-hatirlat
 *
 * Zamanlayıcıya (scheduler) günlük eklenmelidir. Hatırlatma personelin hesabına (varsa) ve kaydı girene gider.
 */
class RemindCertificates extends Command
{
    protected $signature = 'hrm:sertifika-hatirlat';

    protected $description = 'Süresi yaklaşan sertifikalar için hatırlatma gönderir';

    public function handle(OrganizationRunner $runner): int
    {
        $sent = 0;

        $runner->forEachActive(function ($organization) use (&$sent) {
            $settings = app(HrmSettings::class);
            if (! $settings->moduleEnabled('egitim') || ! $settings->featureEnabled('egitim', 'sertifika')) {
                return;
            }
            $days = (int) ($settings->row()->certificate_reminder_days ?? 30);
            $mail = $settings->featureEnabled('bildirim', 'eposta');

            $certs = HrmCertificate::with('employee.membership')->whereNull('superseded_at')->whereNull('reminded_at')
                ->whereNotNull('valid_until')->whereBetween('valid_until', [today()->toDateString(), today()->addDays($days)->toDateString()])->get();

            foreach ($certs as $c) {
                if (! $c->employee || ! $c->employee->isActive()) {
                    continue;
                }
                $userIds = collect([$c->employee->membership?->user_id, $c->created_by_user_id])->filter()->unique();
                foreach (User::whereIn('id', $userIds)->get() as $user) {
                    try {
                        $user->notify(new CertificateExpiring($organization, $c->title, $c->valid_until->format('d.m.Y'), $mail));
                        $sent++;
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
                $c->update(['reminded_at' => now()]);
            }
        });

        $this->info("{$sent} hatırlatma gönderildi.");

        return self::SUCCESS;
    }
}
