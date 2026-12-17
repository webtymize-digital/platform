<?php

namespace Modules\Hrm;

use App\Core\Modules\ModuleServiceProvider;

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
}
