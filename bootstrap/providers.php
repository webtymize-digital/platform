<?php

use App\Admin\Providers\AdminServiceProvider;
use App\Core\Providers\CoreServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    AdminServiceProvider::class,
];
