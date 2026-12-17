<?php

namespace App\Core\Providers;

use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Her istekte (ve her kuyruk işinde) temiz bir "aktif firma" nesnesi
        $this->app->scoped(CurrentOrganization::class);
    }
}
