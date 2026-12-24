<?php

namespace Modules\Hrm\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Hrm\Support\AttendanceDefaults;
use Modules\Hrm\Support\BelgeUcretDefaults;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmRoles;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Support\LeaveDefaults;
use Modules\Hrm\Support\ProcessDefaults;
use Symfony\Component\HttpFoundation\Response;

/** Her İK isteğinin başında: önbellekleri sıfırlar, hazır rollerin ve firma ayarının var olmasını sağlar. */
class HrmBootstrap
{
    public function __construct(private HrmSettings $settings, private HrmAccess $access, private EmployeeAccess $employees) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->settings->forget();
        $this->access->forget();
        $this->employees->forget();

        HrmRoles::ensureDefaults();
        $this->settings->row();
        LeaveDefaults::ensure($this->settings);
        BelgeUcretDefaults::ensure($this->settings);
        ProcessDefaults::ensure($this->settings);
        AttendanceDefaults::ensure($this->settings);

        return $next($request);
    }
}
