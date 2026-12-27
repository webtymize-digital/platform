<?php

namespace Modules\Hrm\Http\Controllers;

use Illuminate\View\View;
use Modules\Hrm\Support\ModuleOverview;

/** Modüllerin "Genel Bakış" sayfası: alt sekmelerden bağımsız özet, hatırlatma ve kısayollar. */
class OverviewController
{
    public function __construct(private ModuleOverview $overview) {}

    public function show(string $module): View
    {
        return view('hrm::overview', ['module' => $module, 'data' => $this->overview->build($module)]);
    }
}
