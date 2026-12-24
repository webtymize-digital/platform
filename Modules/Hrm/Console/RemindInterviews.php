<?php

namespace Modules\Hrm\Console;

use App\Core\Tenancy\OrganizationRunner;
use App\Models\User;
use Illuminate\Console\Command;
use Modules\Hrm\Models\HrmInterview;
use Modules\Hrm\Notifications\InterviewReminder;
use Modules\Hrm\Support\HrmSettings;

/**
 * Önümüzdeki 24 saat içindeki görüşmelerin hatırlatmasını gönderir (her görüşme için bir kez).
 *
 *   php artisan hrm:gorusme-hatirlat
 *
 * Zamanlayıcıya (scheduler) saatlik eklenmelidir. Hatırlatma görüşmecinin hesabına (varsa) ve görüşmeyi planlayana gider.
 */
class RemindInterviews extends Command
{
    protected $signature = 'hrm:gorusme-hatirlat';

    protected $description = 'Yaklaşan işe alım görüşmeleri için hatırlatma gönderir';

    public function handle(OrganizationRunner $runner): int
    {
        $sent = 0;

        $runner->forEachActive(function ($organization) use (&$sent) {
            $settings = app(HrmSettings::class);
            if (! $settings->moduleEnabled('ise_alim') || ! $settings->featureEnabled('ise_alim', 'gorusme')) {
                return;
            }
            $mail = $settings->featureEnabled('bildirim', 'eposta');

            $interviews = HrmInterview::with(['application.posting', 'application.candidate', 'interviewer.membership'])->whereNull('reminded_at')->where('result', 'pending')
                ->whereBetween('scheduled_at', [now(), now()->addHours(24)])->get();

            foreach ($interviews as $i) {
                if ($i->application->candidate->isAnonymized() || ! $i->application->isOpen()) {
                    continue;
                }

                $userIds = collect([$i->interviewer?->membership?->user_id, $i->created_by_user_id])->filter()->unique();
                foreach (User::whereIn('id', $userIds)->get() as $user) {
                    try {
                        $user->notify(new InterviewReminder($organization, $i->scheduled_at->format('d.m.Y H:i'), $i->application->posting?->title ?? 'Aday havuzu', $mail));
                        $sent++;
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
                $i->update(['reminded_at' => now()]);
            }
        });

        $this->info("{$sent} hatırlatma gönderildi.");

        return self::SUCCESS;
    }
}
