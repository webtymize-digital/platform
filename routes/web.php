<?php

use App\Core\Tenancy\CurrentOrganization;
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
        Route::get('/', fn (CurrentOrganization $current) => view('core.home', [
            'organization' => $current->getOrFail(),
        ]))->name('workspace.home');
    });

// ── Ana alan adı: şirket sitesine yönlendir ──
Route::domain($domain)->get('/', fn () => redirect()->away('https://webtymize.com'));
