<?php

namespace Modules\Hrm\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

trait AuthorizesHrm
{
    /** İK yetkisi yoksa 403 verir. Örn: $this->allow($request, 'organizasyon.create') */
    protected function allow(Request $request, string $permission): void
    {
        Gate::forUser($request->user('web'))->authorize('hrm', $permission);
    }
}
