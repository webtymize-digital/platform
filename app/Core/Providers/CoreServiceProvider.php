<?php

namespace App\Core\Providers;

use App\Core\Files\FilePolicy;
use App\Core\Permissions\MemberPolicy;
use App\Core\Subscriptions\Entitlements;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Her istekte (ve her kuyruk işinde) temiz bir "aktif firma" nesnesi
        $this->app->scoped(CurrentOrganization::class);
        $this->app->singleton(Entitlements::class);
    }

    public function boot(): void
    {
        // Firma içi kullanıcı yönetimi yetkileri
        Gate::define('members.view', [MemberPolicy::class, 'view']);
        Gate::define('members.invite', [MemberPolicy::class, 'invite']);
        Gate::define('members.manage', [MemberPolicy::class, 'manage']);
        Gate::define('members.updateRole', [MemberPolicy::class, 'updateRole']);
        Gate::define('members.toggleStatus', [MemberPolicy::class, 'toggleStatus']);
        Gate::define('members.delete', [MemberPolicy::class, 'delete']);
        Gate::define('members.products', [MemberPolicy::class, 'manageProducts']);
        Gate::define('invitations.manage', [MemberPolicy::class, 'manageInvitation']);

        // Ayarlar ve işlem kayıtları: Sahip ve Yönetici; firma adı: yalnızca Sahip
        Gate::define('settings.manage', [MemberPolicy::class, 'view']);
        Gate::define('settings.rename', [MemberPolicy::class, 'owner']);
        Gate::define('audit.view', [MemberPolicy::class, 'view']);
        Gate::define('subscription.view', [MemberPolicy::class, 'owner']);
        Gate::define('billing.manage', [MemberPolicy::class, 'owner']);

        // Ortak dosyalar
        Gate::define('files.download', [FilePolicy::class, 'download']);
        Gate::define('files.delete', [FilePolicy::class, 'delete']);
    }
}
