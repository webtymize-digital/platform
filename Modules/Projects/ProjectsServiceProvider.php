<?php

namespace Modules\Projects;

use App\Core\Modules\ModuleServiceProvider;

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
}
