<?php

use App\Core\Authentication\Http\LoginController;
use App\Core\Tenancy\CurrentOrganization;
use App\Core\Tenancy\EnsureOrganizationMember;
use App\Core\Tenancy\ResolveOrganization;
use Illuminate\Support\Facades\Route;

$domain = config('platform.domain');

// ── Webtymize yönetim paneli: panel.<domain> (Core 2'de doldurulacak) ──
Route::domain(config('platform.panel_subdomain').'.'.$domain)->group(function () {
    Route::get('/', fn () => view('core.panel-home'))->name('panel.home');
});

// ── Müşteri çalışma alanı: <firma>.<domain> ──
Route::domain('{organization}.'.$domain)
    ->middleware(ResolveOrganization::class)
    ->group(function () {
        // Giriş / çıkış
        Route::get('/giris', [LoginController::class, 'show'])->name('login');
        Route::post('/giris', [LoginController::class, 'store'])->name('login.store');
        Route::post('/cikis', [LoginController::class, 'destroy'])->name('logout');

        // Giriş gerektiren sayfalar: yalnızca bu firmanın aktif üyeleri
        Route::middleware(['auth', EnsureOrganizationMember::class])->group(function () {
            Route::get('/', fn (CurrentOrganization $current) => view('core.home', [
                'organization' => $current->getOrFail(),
                'membership' => $current->membership(),
            ]))->name('workspace.home');
        });
    });

// ── Ana alan adı: şirket sitesine yönlendir ──
Route::domain($domain)->get('/', fn () => redirect()->away('https://webtymize.com'));
