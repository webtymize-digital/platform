<?php

namespace Modules\Hrm\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Hrm\Support\Catalog;
use Modules\Hrm\Support\Dashboard;
use Modules\Hrm\Support\HrmAccess;

class HomeController
{
    public function __construct(private HrmAccess $access, private Dashboard $dashboard) {}

    public function home(Request $request): View
    {
        return view('hrm::home', [
            'modules' => collect($this->access->visibleModules())->mapWithKeys(fn ($m) => [$m => Catalog::modules()[$m]]),
            'board' => $this->dashboard->build((int) $request->user('web')->id),
        ]);
    }

    /** Ürün bilgisi: ad, sürüm, telif ve modül listesi. */
    public function about(): View
    {
        return view('hrm::about', ['version' => Catalog::VERSION, 'modules' => Catalog::modules()]);
    }

    /** Henüz geliştirilmemiş modüllerin geçici sayfası. */
    public function module(string $module): View|RedirectResponse
    {
        $def = Catalog::modules()[$module];

        // Hazır modüller kendi sayfasına gider
        if ($def['ready']) {
            return redirect()->route("hrm.{$module}.index");
        }

        return view('hrm::module', ['key' => $module, 'module' => $def]);
    }
}
