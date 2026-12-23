<?php

use Illuminate\Support\Facades\Route;
use Modules\Hrm\Http\Controllers\HomeController;
use Modules\Hrm\Http\Controllers\RoleController;
use Modules\Hrm\Http\Controllers\SettingsController;
use Modules\Hrm\Http\Middleware\EnsureHrmModule;
use Modules\Hrm\Http\Middleware\HrmBootstrap;

/*
 * İnsan Kaynakları rotaları. Buradaki her rota otomatik olarak korunur:
 * yalnızca bu ürünün aboneliği olan firmalarda, ürün erişimi olan kullanıcılar görebilir.
 * Rota adları "hrm." ile başlar, adresler "/ik" ile.
 * Modül sayfaları ayrıca EnsureHrmModule ile korunur (kapalı modül 404, yetkisiz 403).
 */
Route::middleware(HrmBootstrap::class)->group(function () {
    Route::get('/', [HomeController::class, 'home'])->name('home');

    // Henüz geliştirilmemiş modüllerin geçici sayfası; modül hazır oldukça kendi rotalarıyla yer değiştirir
    Route::get('/modul/{module}', [HomeController::class, 'module'])->middleware(EnsureHrmModule::class)->name('module');

    // Modül 14: ayarlar ve roller (her zaman açık; yetki kontrolü controller'da)
    Route::get('/ayarlar', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/ayarlar', [SettingsController::class, 'update'])->name('settings.update');

    Route::get('/roller', [RoleController::class, 'index'])->name('roles.index');
    Route::get('/roller/yeni', [RoleController::class, 'create'])->name('roles.create');
    Route::post('/roller', [RoleController::class, 'store'])->name('roles.store');
    Route::get('/roller/{role}/duzenle', [RoleController::class, 'edit'])->whereNumber('role')->name('roles.edit');
    Route::put('/roller/{role}', [RoleController::class, 'update'])->whereNumber('role')->name('roles.update');
    Route::delete('/roller/{role}', [RoleController::class, 'destroy'])->whereNumber('role')->name('roles.destroy');
    Route::put('/roller/atama/{membership}', [RoleController::class, 'assign'])->whereNumber('membership')->name('roles.assign');
});
