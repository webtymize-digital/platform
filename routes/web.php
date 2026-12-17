<?php

use App\Admin\Http\Controllers\AdminLoginController;
use App\Admin\Http\Controllers\InvitationController;
use App\Admin\Http\Controllers\OrganizationController;
use App\Admin\Http\Middleware\AuthenticateAdmin;
use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Http\AcceptInvitationController;
use App\Core\Memberships\Http\MemberController;
use App\Core\Tenancy\CurrentOrganization;
use App\Core\Tenancy\EnsureOrganizationMember;
use App\Core\Tenancy\ResolveOrganization;
use Illuminate\Support\Facades\Route;

$domain = config('platform.domain');

// ── Webtymize yönetim paneli: panel.<domain> (ayrı hesaplar, "admin" guard'ı) ──
Route::domain(config('platform.panel_subdomain').'.'.$domain)->group(function () {
    Route::get('/giris', [AdminLoginController::class, 'show'])->name('panel.login');
    Route::post('/giris', [AdminLoginController::class, 'store'])->name('panel.login.store');
    Route::post('/cikis', [AdminLoginController::class, 'destroy'])->name('panel.logout');

    Route::middleware(AuthenticateAdmin::class)->group(function () {
        Route::get('/', fn () => redirect()->route('panel.organizations.index'))->name('panel.home');

        Route::get('/firmalar', [OrganizationController::class, 'index'])->name('panel.organizations.index');
        Route::get('/firmalar/yeni', [OrganizationController::class, 'create'])->name('panel.organizations.create');
        Route::post('/firmalar', [OrganizationController::class, 'store'])->name('panel.organizations.store');
        Route::get('/firmalar/{organization}', [OrganizationController::class, 'edit'])->whereNumber('organization')->name('panel.organizations.edit');
        Route::put('/firmalar/{organization}', [OrganizationController::class, 'update'])->whereNumber('organization')->name('panel.organizations.update');

        Route::post('/firmalar/{organization}/davetler', [InvitationController::class, 'store'])->whereNumber('organization')->name('panel.invitations.store');
        Route::post('/firmalar/{organization}/davetler/{invitation}/yeniden-gonder', [InvitationController::class, 'resend'])
            ->whereNumber(['organization', 'invitation'])->name('panel.invitations.resend');
    });
});

// ── Müşteri çalışma alanı: <firma>.<domain> ("web" guard'ı) ──
Route::domain('{organization}.'.$domain)
    ->middleware(ResolveOrganization::class)
    ->group(function () {
        // Giriş / çıkış
        Route::get('/giris', [LoginController::class, 'show'])->name('login');
        Route::post('/giris', [LoginController::class, 'store'])->name('login.store');
        Route::post('/cikis', [LoginController::class, 'destroy'])->name('logout');

        // Davet kabulü (giriş gerektirmez; kod tek kullanımlık ve süreli)
        Route::get('/davet/{token}', [AcceptInvitationController::class, 'show'])->where('token', '[A-Za-z0-9]{64}')->name('invitation.show');
        Route::post('/davet/{token}', [AcceptInvitationController::class, 'accept'])->where('token', '[A-Za-z0-9]{64}')->name('invitation.accept');

        // Giriş gerektiren sayfalar: yalnızca bu firmanın aktif üyeleri
        Route::middleware(['auth:web', EnsureOrganizationMember::class])->group(function () {
            Route::get('/', fn (CurrentOrganization $current) => view('core.home', [
                'organization' => $current->getOrFail(),
                'membership' => $current->membership(),
            ]))->name('workspace.home');

            // Kullanıcı yönetimi (Sahip ve Yönetici; yetkiler MemberPolicy'de)
            Route::get('/kullanicilar', [MemberController::class, 'index'])->name('members.index');
            Route::post('/kullanicilar/davet', [MemberController::class, 'invite'])->name('members.invite');
            Route::put('/kullanicilar/{membership}/rol', [MemberController::class, 'updateRole'])->whereNumber('membership')->name('members.role');
            Route::post('/kullanicilar/{membership}/durum', [MemberController::class, 'toggleStatus'])->whereNumber('membership')->name('members.status');
            Route::post('/kullanicilar/davetler/{invitation}/yeniden-gonder', [MemberController::class, 'resendInvitation'])->whereNumber('invitation')->name('members.invitations.resend');
            Route::delete('/kullanicilar/davetler/{invitation}', [MemberController::class, 'cancelInvitation'])->whereNumber('invitation')->name('members.invitations.cancel');
        });
    });

// ── Ana alan adı: şirket sitesine yönlendir ──
Route::domain($domain)->get('/', fn () => redirect()->away('https://webtymize.com'));
