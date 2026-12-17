<?php

namespace Modules\Crm;

use App\Core\Modules\ModuleServiceProvider;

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
}
