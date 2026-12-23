<?php

namespace Modules\Hrm\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Hrm\Support\Catalog;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\Response;

/**
 * Modül sayfalarını korur. Kullanım: EnsureHrmModule::class.':izin' ya da rotada {module} parametresi varsa parametresiz.
 * Modül firmada kapalıysa 404 (menüde de görünmez), açık ama kullanıcının görüntüleme yetkisi yoksa 403.
 */
class EnsureHrmModule
{
    public function __construct(private HrmSettings $settings, private HrmAccess $access) {}

    public function handle(Request $request, Closure $next, ?string $module = null): Response
    {
        $module ??= (string) $request->route('module');

        abort_unless(array_key_exists($module, Catalog::modules()), 404);
        abort_unless($this->settings->moduleEnabled($module), 404);
        abort_unless($this->access->can("{$module}.view"), 403, 'Bu modülü görüntüleme yetkiniz yok.');

        return $next($request);
    }
}
