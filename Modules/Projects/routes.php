<?php

use Illuminate\Support\Facades\Route;
use Modules\Projects\Http\Controllers\AutomationController;
use Modules\Projects\Http\Controllers\BoardController;
use Modules\Projects\Http\Controllers\CalendarController;
use Modules\Projects\Http\Controllers\PreferenceController;
use Modules\Projects\Http\Controllers\ReportController;
use Modules\Projects\Http\Controllers\SearchController;
use Modules\Projects\Http\Controllers\HomeController;
use Modules\Projects\Http\Controllers\ImportController;
use Modules\Projects\Http\Controllers\ProjectController;
use Modules\Projects\Http\Controllers\QuickSearchController;
use Modules\Projects\Http\Controllers\TaskController;

/*
 * Proje Yönetimi rotaları. Buradaki her rota otomatik olarak korunur:
 * yalnızca bu ürünün aboneliği olan firmalarda, ürün erişimi olan kullanıcılar görebilir.
 * Rota adları "projects." ile başlar, adresler "/projeler" ile.
 * Proje, pano ve görev erişimi ayrıca ProjectsAccess ile denetlenir (projeye üye olmayan 404 görür).
 */
Route::get('/', [HomeController::class, 'home'])->name('home');
Route::get('/hakkinda', [HomeController::class, 'about'])->name('about');
Route::get('/gorevlerim', [HomeController::class, 'mine'])->name('mine');
Route::get('/takvim', [CalendarController::class, 'index'])->name('calendar');
Route::get('/ara', [SearchController::class, 'index'])->name('search');
Route::get('/hizli-ara', QuickSearchController::class)->name('quicksearch');
Route::post('/ara/kaydet', [SearchController::class, 'save'])->name('search.save');
Route::delete('/ara/kayitli/{filter}', [SearchController::class, 'destroy'])->whereNumber('filter')->name('search.destroy');
Route::get('/raporlar', [ReportController::class, 'index'])->name('reports');
Route::get('/bildirim-tercihleri', [PreferenceController::class, 'edit'])->name('preferences.edit');
Route::put('/bildirim-tercihleri', [PreferenceController::class, 'update'])->name('preferences.update');
Route::put('/ana-sayfa-kartlari', [PreferenceController::class, 'updateCards'])->name('preferences.cards');

Route::prefix('p')->group(function () {
    Route::get('/', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/yeni', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/', [ProjectController::class, 'store'])->name('projects.store');

    Route::prefix('{project}')->whereNumber('project')->group(function () {
        Route::get('/', [ProjectController::class, 'show'])->name('projects.show');
        Route::get('/ac', [ProjectController::class, 'open'])->name('projects.open');
        Route::get('/duzenle', [ProjectController::class, 'edit'])->name('projects.edit');
        Route::put('/', [ProjectController::class, 'update'])->name('projects.update');
        Route::post('/arsivle', [ProjectController::class, 'archive'])->name('projects.archive');
        Route::post('/geri-al', [ProjectController::class, 'restore'])->name('projects.restore');
        Route::delete('/', [ProjectController::class, 'destroy'])->name('projects.destroy');

        Route::post('/uyeler', [ProjectController::class, 'addMember'])->name('members.store');
        Route::put('/uyeler/{member}', [ProjectController::class, 'updateMember'])->whereNumber('member')->name('members.update');
        Route::delete('/uyeler/{member}', [ProjectController::class, 'removeMember'])->whereNumber('member')->name('members.destroy');

        Route::get('/otomasyon', [AutomationController::class, 'index'])->name('automations.index');
        Route::post('/otomasyon', [AutomationController::class, 'store'])->name('automations.store');
        Route::post('/otomasyon/{rule}/degistir', [AutomationController::class, 'toggle'])->whereNumber('rule')->name('automations.toggle');
        Route::delete('/otomasyon/{rule}', [AutomationController::class, 'destroy'])->whereNumber('rule')->name('automations.destroy');

        Route::post('/pano', [BoardController::class, 'store'])->name('boards.store');
        Route::get('/pano/{board}', [BoardController::class, 'show'])->whereNumber('board')->name('boards.show');
    });
});

Route::prefix('pano/{board}')->whereNumber('board')->group(function () {
    Route::put('/', [BoardController::class, 'update'])->name('boards.update');
    Route::delete('/', [BoardController::class, 'destroy'])->name('boards.destroy');
    Route::post('/sutun', [BoardController::class, 'storeColumn'])->name('columns.store');
    Route::get('/yeni-gorev', [TaskController::class, 'create'])->name('tasks.create');
    Route::post('/gorev', [TaskController::class, 'store'])->name('tasks.store');
});

Route::prefix('sutun/{column}')->whereNumber('column')->group(function () {
    Route::put('/', [BoardController::class, 'updateColumn'])->name('columns.update');
    Route::post('/kaydir', [BoardController::class, 'shiftColumn'])->name('columns.shift');
    Route::delete('/', [BoardController::class, 'destroyColumn'])->name('columns.destroy');
});

Route::prefix('gorev/{task}')->whereNumber('task')->group(function () {
    Route::get('/', [TaskController::class, 'show'])->name('tasks.show');
    Route::put('/', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('/', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::post('/tasi', [TaskController::class, 'move'])->name('tasks.move');
    Route::post('/alt-gorev', [TaskController::class, 'storeSubtask'])->name('subtasks.store');
    Route::post('/yorum', [TaskController::class, 'storeComment'])->name('comments.store');
    Route::post('/dosya', [TaskController::class, 'storeFile'])->name('files.store');
});
Route::post('/alt-gorev/{subtask}/degistir', [TaskController::class, 'toggleSubtask'])->whereNumber('subtask')->name('subtasks.toggle');
Route::delete('/alt-gorev/{subtask}', [TaskController::class, 'destroySubtask'])->whereNumber('subtask')->name('subtasks.destroy');
Route::put('/yorum/{comment}', [TaskController::class, 'updateComment'])->whereNumber('comment')->name('comments.update');
Route::delete('/yorum/{comment}', [TaskController::class, 'destroyComment'])->whereNumber('comment')->name('comments.destroy');

// Kanboard aktarımı (yalnızca sistem yöneticisi)
Route::prefix('kanboard-aktarimi')->name('import.')->group(function () {
    Route::get('/', [ImportController::class, 'index'])->name('index');
    Route::get('/ekler', [ImportController::class, 'filesForm'])->name('files');
    Route::post('/ekler', [ImportController::class, 'filesRun'])->name('files.run');
    Route::post('/', [ImportController::class, 'upload'])->name('upload');
    Route::get('/{token}', [ImportController::class, 'preview'])->name('preview');
    Route::post('/{token}/aktar', [ImportController::class, 'run'])->name('run');
});
