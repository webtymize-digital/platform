<?php

use Illuminate\Support\Facades\Route;
use Modules\Crm\Http\Controllers\CompanyController;
use Modules\Crm\Http\Controllers\ContactController;
use Modules\Crm\Http\Controllers\HomeController;
use Modules\Crm\Http\Controllers\QuickSearchController;
use Modules\Crm\Http\Controllers\SettingsController;

/*
 * CRM rotaları. Buradaki her rota otomatik olarak korunur:
 * yalnızca bu ürünün aboneliği olan firmalarda, ürün erişimi olan kullanıcılar görebilir.
 * Rota adları "crm." ile başlar, adresler "/crm" ile.
 * Kayıt erişimi ayrıca CrmAccess ile denetlenir (görme yetkisi olmayan 404 görür).
 */
Route::get('/', [HomeController::class, 'home'])->name('home');
Route::get('/hakkinda', [HomeController::class, 'about'])->name('about');
Route::get('/hizli-ara', QuickSearchController::class)->name('quicksearch');

Route::prefix('sirketler')->group(function () {
    Route::get('/', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/yeni', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('/', [CompanyController::class, 'store'])->name('companies.store');
    Route::prefix('{company}')->whereNumber('company')->group(function () {
        Route::get('/', [CompanyController::class, 'show'])->name('companies.show');
        Route::get('/duzenle', [CompanyController::class, 'edit'])->name('companies.edit');
        Route::put('/', [CompanyController::class, 'update'])->name('companies.update');
        Route::post('/arsivle', [CompanyController::class, 'archive'])->name('companies.archive');
        Route::delete('/', [CompanyController::class, 'destroy'])->name('companies.destroy');
    });
});

Route::prefix('kisiler')->group(function () {
    Route::get('/', [ContactController::class, 'index'])->name('contacts.index');
    Route::get('/yeni', [ContactController::class, 'create'])->name('contacts.create');
    Route::post('/', [ContactController::class, 'store'])->name('contacts.store');
    Route::prefix('{contact}')->whereNumber('contact')->group(function () {
        Route::get('/', [ContactController::class, 'show'])->name('contacts.show');
        Route::get('/duzenle', [ContactController::class, 'edit'])->name('contacts.edit');
        Route::put('/', [ContactController::class, 'update'])->name('contacts.update');
        Route::post('/arsivle', [ContactController::class, 'archive'])->name('contacts.archive');
        Route::delete('/', [ContactController::class, 'destroy'])->name('contacts.destroy');
    });
});

Route::prefix('ayarlar')->group(function () {
    Route::get('/', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/', [SettingsController::class, 'store'])->name('settings.store');
    Route::put('/{option}', [SettingsController::class, 'update'])->whereNumber('option')->name('settings.update');
    Route::delete('/{option}', [SettingsController::class, 'destroy'])->whereNumber('option')->name('settings.destroy');
});
