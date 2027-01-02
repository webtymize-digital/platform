<?php

namespace Modules\Crm;

use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Crm\Console\RemindTasks;

/** CRM modülü: abc.webtymize.com/crm */
class CrmServiceProvider extends ModuleServiceProvider
{
    protected function productKey(): string
    {
        return 'crm';
    }

    protected function pathPrefix(): string
    {
        return 'crm';
    }

    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function boot(): void
    {
        parent::boot();

        // Hatırlatma zamanı gelen görevler: sunucuda yalnızca `php artisan schedule:run` dakikada bir çalıştırılır
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('crm:gorev-hatirlat')->everyFiveMinutes()->withoutOverlapping();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RemindTasks::class]);
        }
    }
}
