<?php

use Illuminate\Support\Facades\Route;
use Modules\Crm\Http\Controllers\ActivityController;
use Modules\Crm\Http\Controllers\AnnouncementController;
use Modules\Crm\Http\Controllers\CompanyController;
use Modules\Crm\Http\Controllers\ContactController;
use Modules\Crm\Http\Controllers\EmailController;
use Modules\Crm\Http\Controllers\EmailTemplateController;
use Modules\Crm\Http\Controllers\FieldRuleController;
use Modules\Crm\Http\Controllers\HomeController;
use Modules\Crm\Http\Controllers\ImportController;
use Modules\Crm\Http\Controllers\LabelController;
use Modules\Crm\Http\Controllers\LeadController;
use Modules\Crm\Http\Controllers\OpportunityController;
use Modules\Crm\Http\Controllers\PipelineController;
use Modules\Crm\Http\Controllers\PreferenceController;
use Modules\Crm\Http\Controllers\QuickSearchController;
use Modules\Crm\Http\Controllers\ReportController;
use Modules\Crm\Http\Controllers\SettingsController;
use Modules\Crm\Http\Controllers\TaskController;

/*
 * CRM rotaları. Buradaki her rota otomatik olarak korunur:
 * yalnızca bu ürünün aboneliği olan firmalarda, ürün erişimi olan kullanıcılar görebilir.
 * Rota adları "crm." ile başlar, adresler "/crm" ile.
 * Kayıt erişimi ayrıca CrmAccess ile denetlenir (görme yetkisi olmayan 404 görür).
 */
Route::get('/', [HomeController::class, 'home'])->name('home');
Route::get('/raporlar', [ReportController::class, 'index'])->name('reports.index');
Route::get('/hakkinda', [HomeController::class, 'about'])->name('about');
Route::get('/hizli-ara', QuickSearchController::class)->name('quicksearch');

Route::prefix('sirketler')->group(function () {
    Route::get('/', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/disa-aktar', [CompanyController::class, 'export'])->middleware('throttle:20,1')->name('companies.export');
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
    Route::get('/disa-aktar', [ContactController::class, 'export'])->middleware('throttle:20,1')->name('contacts.export');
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
    Route::get('/disa-aktar', [LeadController::class, 'export'])->middleware('throttle:20,1')->name('leads.export');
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
    Route::get('/disa-aktar', [OpportunityController::class, 'export'])->middleware('throttle:20,1')->name('opportunities.export');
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

Route::prefix('gorevler')->group(function () {
    Route::get('/', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('/yeni', [TaskController::class, 'create'])->name('tasks.create');
    Route::post('/', [TaskController::class, 'store'])->name('tasks.store');
    Route::prefix('{task}')->whereNumber('task')->group(function () {
        Route::get('/', [TaskController::class, 'show'])->name('tasks.show');
        Route::get('/duzenle', [TaskController::class, 'edit'])->name('tasks.edit');
        Route::put('/', [TaskController::class, 'update'])->name('tasks.update');
        Route::post('/durum', [TaskController::class, 'status'])->name('tasks.status');
        Route::delete('/', [TaskController::class, 'destroy'])->name('tasks.destroy');
    });
});

Route::prefix('aktiviteler')->group(function () {
    Route::get('/', [ActivityController::class, 'index'])->name('activities.index');
    Route::post('/', [ActivityController::class, 'store'])->name('activities.store');
    Route::delete('/{activity}', [ActivityController::class, 'destroy'])->whereNumber('activity')->name('activities.destroy');
});

Route::post('/eposta/gonder', [EmailController::class, 'send'])->middleware('throttle:30,1')->name('email.send');

Route::get('/bildirim-tercihleri', [PreferenceController::class, 'edit'])->name('preferences.edit');
Route::put('/bildirim-tercihleri', [PreferenceController::class, 'update'])->name('preferences.update');
Route::put('/bildirim-tercihleri/eposta-hesabi', [PreferenceController::class, 'smtp'])->name('preferences.smtp');
Route::delete('/bildirim-tercihleri/eposta-hesabi', [PreferenceController::class, 'smtpRemove'])->name('preferences.smtp.remove');

Route::prefix('ayarlar/eposta-sablonlari')->group(function () {
    Route::get('/', [EmailTemplateController::class, 'index'])->name('templates.index');
    Route::post('/', [EmailTemplateController::class, 'store'])->name('templates.store');
    Route::put('/{template}', [EmailTemplateController::class, 'update'])->whereNumber('template')->name('templates.update');
    Route::delete('/{template}', [EmailTemplateController::class, 'destroy'])->whereNumber('template')->name('templates.destroy');
});

Route::get('ayarlar/alanlar', [FieldRuleController::class, 'index'])->name('fields.index');
Route::put('ayarlar/alanlar/{entity}', [FieldRuleController::class, 'update'])->name('fields.update');
Route::get('ayarlar/etiketler', [LabelController::class, 'index'])->name('labels.index');
Route::put('ayarlar/etiketler', [LabelController::class, 'update'])->name('labels.update');
Route::delete('ayarlar/etiketler', [LabelController::class, 'destroy'])->name('labels.destroy');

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

Route::prefix('iceaktar')->group(function () {
    Route::get('/', [ImportController::class, 'index'])->name('import.index');
    Route::get('/sablon/{entity}', [ImportController::class, 'template'])->name('import.template');
    Route::post('/', [ImportController::class, 'upload'])->middleware('throttle:10,1')->name('import.upload');
    Route::get('/eslestir/{token}', [ImportController::class, 'map'])->name('import.map');
    Route::post('/eslestir/{token}', [ImportController::class, 'run'])->middleware('throttle:10,1')->name('import.run');
    Route::get('/rapor/{token}', [ImportController::class, 'report'])->name('import.report');
});

Route::prefix('duyurular')->group(function () {
    Route::get('/', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('/yonetim', [AnnouncementController::class, 'manage'])->name('announcements.manage');
    Route::get('/yeni', [AnnouncementController::class, 'create'])->name('announcements.create');
    Route::post('/', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::prefix('{id}')->whereNumber('id')->group(function () {
        Route::get('/', [AnnouncementController::class, 'show'])->name('announcements.show');
        Route::get('/gorsel', [AnnouncementController::class, 'image'])->name('announcements.image');
        Route::get('/duzenle', [AnnouncementController::class, 'edit'])->name('announcements.edit');
        Route::put('/', [AnnouncementController::class, 'update'])->name('announcements.update');
        Route::delete('/', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    });
});
