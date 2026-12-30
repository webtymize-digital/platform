<?php

namespace Modules\Projects;

use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use App\Core\Files\FileStorage;
use Modules\Projects\Console\RemindDueTasks;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Support\ProjectsAccess;

/** Proje Yönetimi modülü: abc.webtymize.com/projeler */
class ProjectsServiceProvider extends ModuleServiceProvider
{
    protected function productKey(): string
    {
        return 'projects';
    }

    protected function pathPrefix(): string
    {
        return 'projeler';
    }

    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function boot(): void
    {
        parent::boot();

        // Görev eklerini, görevi görebilen proje üyeleri indirebilir (silme çekirdek kuralıyla: yükleyen ya da firma yöneticisi)
        FileStorage::authorizeOwnerUsing((new ProjectTask)->getMorphClass(), function ($user, $file) {
            $task = ProjectTask::with('project')->find($file->owner_id);

            return $task !== null && $task->project !== null && app(ProjectsAccess::class)->canView($task->project);
        });

        // Günlük teslim hatırlatması: sunucuda yalnızca `php artisan schedule:run` dakikada bir çalıştırılır
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('projects:teslim-hatirlat')->dailyAt('08:15')->timezone('Europe/Istanbul')->withoutOverlapping();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RemindDueTasks::class]);
        }
    }
}
