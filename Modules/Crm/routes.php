<?php

use Illuminate\Support\Facades\Route;
use Modules\Crm\Http\Controllers\CompanyController;
use Modules\Crm\Http\Controllers\ContactController;
use Modules\Crm\Http\Controllers\HomeController;
use Modules\Crm\Http\Controllers\LeadController;
use Modules\Crm\Http\Controllers\OpportunityController;
use Modules\Crm\Http\Controllers\PipelineController;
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

Route::prefix('potansiyeller')->group(function () {
    Route::get('/', [LeadController::class, 'index'])->name('leads.index');
    Route::get('/yeni', [LeadController::class, 'create'])->name('leads.create');
    Route::post('/', [LeadController::class, 'store'])->name('leads.store');
    Route::prefix('{lead}')->whereNumber('lead')->group(function () {
        Route::get('/', [LeadController::class, 'show'])->name('leads.show');
        Route::get('/duzenle', [LeadController::class, 'edit'])->name('leads.edit');
        Route::put('/', [LeadController::class, 'update'])->name('leads.update');
        Route::post('/cevir', [LeadController::class, 'convert'])->name('leads.convert');
        Route::post('/arsivle', [LeadController::class, 'archive'])->name('leads.archive');
        Route::delete('/', [LeadController::class, 'destroy'])->name('leads.destroy');
    });
});

Route::prefix('firsatlar')->group(function () {
    Route::get('/', [OpportunityController::class, 'index'])->name('opportunities.index');
    Route::get('/yeni', [OpportunityController::class, 'create'])->name('opportunities.create');
    Route::post('/', [OpportunityController::class, 'store'])->name('opportunities.store');
    Route::prefix('{opportunity}')->whereNumber('opportunity')->group(function () {
        Route::get('/', [OpportunityController::class, 'show'])->name('opportunities.show');
        Route::get('/duzenle', [OpportunityController::class, 'edit'])->name('opportunities.edit');
        Route::put('/', [OpportunityController::class, 'update'])->name('opportunities.update');
        Route::post('/asama', [OpportunityController::class, 'move'])->name('opportunities.move');
        Route::post('/arsivle', [OpportunityController::class, 'archive'])->name('opportunities.archive');
        Route::delete('/', [OpportunityController::class, 'destroy'])->name('opportunities.destroy');
    });
});

Route::prefix('ayarlar/satis-hatlari')->group(function () {
    Route::get('/', [PipelineController::class, 'index'])->name('pipelines.index');
    Route::post('/', [PipelineController::class, 'store'])->name('pipelines.store');
    Route::put('/asama/{stage}', [PipelineController::class, 'updateStage'])->whereNumber('stage')->name('pipelines.stages.update');
    Route::delete('/asama/{stage}', [PipelineController::class, 'destroyStage'])->whereNumber('stage')->name('pipelines.stages.destroy');
    Route::put('/{pipeline}', [PipelineController::class, 'update'])->whereNumber('pipeline')->name('pipelines.update');
    Route::delete('/{pipeline}', [PipelineController::class, 'destroy'])->whereNumber('pipeline')->name('pipelines.destroy');
    Route::post('/{pipeline}/asama', [PipelineController::class, 'storeStage'])->whereNumber('pipeline')->name('pipelines.stages.store');
});

Route::prefix('ayarlar')->group(function () {
    Route::get('/', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/', [SettingsController::class, 'store'])->name('settings.store');
    Route::put('/{option}', [SettingsController::class, 'update'])->whereNumber('option')->name('settings.update');
    Route::delete('/{option}', [SettingsController::class, 'destroy'])->whereNumber('option')->name('settings.destroy');
});
