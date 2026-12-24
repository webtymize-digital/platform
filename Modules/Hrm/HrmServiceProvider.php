<?php

namespace Modules\Hrm;

use App\Core\Files\FileStorage;
use App\Core\Modules\ModuleServiceProvider;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Modules\Hrm\Console\ImportOrangeHrm;
use Modules\Hrm\Console\RemindCertificates;
use Modules\Hrm\Console\RemindInterviews;
use Modules\Hrm\Console\SendReports;
use Modules\Hrm\Models\HrmCandidate;
use Modules\Hrm\Models\HrmEmployee;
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

        if ($this->app->runningInConsole()) {
            $this->commands([ImportOrangeHrm::class, RemindInterviews::class, RemindCertificates::class, SendReports::class]);
        }
    }
}
