<?php

namespace App\Core\Providers;

use App\Core\Permissions\MemberPolicy;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Her istekte (ve her kuyruk işinde) temiz bir "aktif firma" nesnesi
        $this->app->scoped(CurrentOrganization::class);
    }

    public function boot(): void
    {
        // Firma içi kullanıcı yönetimi yetkileri
        Gate::define('members.view', [MemberPolicy::class, 'view']);
        Gate::define('members.invite', [MemberPolicy::class, 'invite']);
        Gate::define('members.manage', [MemberPolicy::class, 'manage']);
        Gate::define('members.updateRole', [MemberPolicy::class, 'updateRole']);
        Gate::define('members.toggleStatus', [MemberPolicy::class, 'toggleStatus']);
        Gate::define('invitations.manage', [MemberPolicy::class, 'manageInvitation']);
    }
}
