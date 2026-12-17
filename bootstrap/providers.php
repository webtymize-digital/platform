<?php

use App\Admin\Providers\AdminServiceProvider;
use App\Core\Providers\CoreServiceProvider;
use App\Providers\AppServiceProvider;
use Modules\Crm\CrmServiceProvider;
use Modules\Hrm\HrmServiceProvider;
use Modules\Projects\ProjectsServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    AdminServiceProvider::class,

    // Ürün modülleri
    ProjectsServiceProvider::class,
    CrmServiceProvider::class,
    HrmServiceProvider::class,
];
