<?php

namespace Modules\Hrm;

use App\Core\Files\FileStorage;
use App\Core\Modules\ModuleServiceProvider;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Hrm\Console\Cleanup;
use Modules\Hrm\Console\ImportOrangeHrm;
use Modules\Hrm\Console\RemindCertificates;
use Modules\Hrm\Console\RemindInterviews;
use Modules\Hrm\Console\SendReports;
use Modules\Hrm\Models\HrmCandidate;
use App\Core\Tenancy\ResolveOrganization;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Modules\Hrm\Http\Middleware\HrmApiAuth;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Support\WebhookDispatcher;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;

/** İnsan Kaynakları modülü: abc.webtymize.com/ik */
class HrmServiceProvider extends ModuleServiceProvider
{
    protected function productKey(): string
    {
        return 'hrm';
    }

    protected function pathPrefix(): string
    {
        return 'ik';
    }

    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function register(): void
    {
        // Her istekte (ve kuyruk işinde) temiz örnek; CurrentOrganization gibi
        $this->app->scoped(HrmSettings::class);
        $this->app->scoped(HrmAccess::class);
        $this->app->scoped(EmployeeAccess::class);
        $this->app->scoped(WebhookDispatcher::class);
    }

    public function boot(): void
    {
        parent::boot();

        // İK yetkisi: Gate::allows('hrm', 'personel.view')  /  @can('hrm', 'izin.approve')
        Gate::define('hrm', fn (User $user, string $permission) => app(HrmAccess::class)->can($permission));

        // Personele bağlı dosyalar (belgeler, fotoğraf) Core'un genel indirme adresinden verilmez:
        // yalnızca İK rotaları (yetki + hassas belge kontrolü + erişim kaydı) üzerinden indirilir.
        FileStorage::authorizeOwnerUsing((new HrmEmployee)->getMorphClass(), fn () => false);
        // Aday dosyaları (özgeçmiş vb.) de yalnızca İK rotasından, işe alım yetkisiyle indirilir.
        FileStorage::authorizeOwnerUsing((new HrmCandidate)->getMorphClass(), fn () => false);
        FileStorage::authorizeOwnerUsing((new \Modules\Hrm\Models\HrmTraining)->getMorphClass(), fn () => false);

        // Salt-okunur API (v1): oturumsuz, anahtar doğrulamalı; önce hız sınırı, sonra firma çözümleme ve anahtar
        Route::domain('{organization}.'.config('platform.domain'))
            ->middleware([ThrottleRequests::class.':120,1', ResolveOrganization::class, HrmApiAuth::class])
            ->prefix('api/hrm/v1')
            ->as('hrm.api.')
            ->group(__DIR__.'/api.php');

        // Webhook olayları: model olaylarından tetiklenir (kayıt hangi ekrandan değişirse değişsin)
        HrmEmployee::created(fn (HrmEmployee $e) => app(WebhookDispatcher::class)->dispatch('personel.olusturuldu', WebhookDispatcher::employeeData($e)));
        HrmEmployee::updated(function (HrmEmployee $e) {
            if ($e->wasChanged('status') && $e->status === HrmEmployee::STATUS_LEFT) {
                app(WebhookDispatcher::class)->dispatch('personel.ayrildi', WebhookDispatcher::employeeData($e));
            } elseif (array_diff(array_keys($e->getChanges()), ['updated_at']) !== []) {
                app(WebhookDispatcher::class)->dispatch('personel.guncellendi', WebhookDispatcher::employeeData($e));
            }
        });
        HrmLeaveRequest::created(function (HrmLeaveRequest $l) {
            $event = ['pending' => 'izin.talep_edildi', 'approved' => 'izin.onaylandi'][$l->status] ?? null;
            $event && app(WebhookDispatcher::class)->dispatch($event, WebhookDispatcher::leaveData($l));
        });
        HrmLeaveRequest::updated(function (HrmLeaveRequest $l) {
            $event = $l->wasChanged('status') ? (['approved' => 'izin.onaylandi', 'rejected' => 'izin.reddedildi', 'cancelled' => 'izin.iptal_edildi'][$l->status] ?? null) : null;
            $event && app(WebhookDispatcher::class)->dispatch($event, WebhookDispatcher::leaveData($l));
        });

        // Zamanlanmış görevler: sunucuda yalnızca `php artisan schedule:run` dakikada bir çalıştırılır
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('hrm:gorusme-hatirlat')->hourly()->withoutOverlapping();
            $schedule->command('hrm:sertifika-hatirlat')->dailyAt('08:00')->timezone('Europe/Istanbul')->withoutOverlapping();
            $schedule->command('hrm:rapor-gonder')->dailyAt('07:30')->timezone('Europe/Istanbul')->withoutOverlapping();
            $schedule->command('hrm:temizlik')->dailyAt('03:30')->timezone('Europe/Istanbul')->withoutOverlapping();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ImportOrangeHrm::class, RemindInterviews::class, RemindCertificates::class, SendReports::class, Cleanup::class]);
        }
    }
}
