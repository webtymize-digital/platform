<?php

namespace App\Admin\Providers;

use App\Admin\Console\CreateAdminUser;
use App\Admin\Models\AdminUser;
use Illuminate\Support\ServiceProvider;

class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Panel için ayrı giriş sistemi: "admin" guard'ı, admin_users tablosu
        config([
            'auth.guards.admin' => ['driver' => 'session', 'provider' => 'admin_users'],
            'auth.providers.admin_users' => ['driver' => 'eloquent', 'model' => AdminUser::class],
        ]);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CreateAdminUser::class]);
        }
    }
}
