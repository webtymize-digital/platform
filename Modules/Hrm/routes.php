<?php

use Illuminate\Support\Facades\Route;
use Modules\Hrm\Http\Controllers\AbsenceController;
use Modules\Hrm\Http\Controllers\DepartmentController;
use Modules\Hrm\Http\Controllers\EmployeeController;
use Modules\Hrm\Http\Controllers\HolidayController;
use Modules\Hrm\Http\Controllers\HomeController;
use Modules\Hrm\Http\Controllers\LeaveBalanceController;
use Modules\Hrm\Http\Controllers\LeaveCalendarController;
use Modules\Hrm\Http\Controllers\LeaveRequestController;
use Modules\Hrm\Http\Controllers\LeaveTypeController;
use Modules\Hrm\Http\Controllers\LookupController;
use Modules\Hrm\Http\Controllers\OrganizationController;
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

    // Modül 1: Personel (kapsam ve alan yetkileri controller'da; kapsam dışı kayıt 404)
    Route::middleware(EnsureHrmModule::class.':personel')->prefix('personel')->name('personel.')->group(function () {
        Route::get('/', [EmployeeController::class, 'index'])->name('index');
        Route::get('/disa-aktar', [EmployeeController::class, 'export'])->name('export');
        Route::get('/yeni', [EmployeeController::class, 'create'])->name('create');
        Route::post('/', [EmployeeController::class, 'store'])->name('store');

        Route::prefix('{employee}')->whereNumber('employee')->group(function () {
            Route::get('/', [EmployeeController::class, 'show'])->name('show');
            Route::get('/duzenle', [EmployeeController::class, 'edit'])->name('edit');
            Route::put('/', [EmployeeController::class, 'update'])->name('update');
            Route::get('/fotograf', [EmployeeController::class, 'photo'])->name('photo');
            Route::post('/ayrildi', [EmployeeController::class, 'leave'])->name('leave');
            Route::post('/yeniden-ise-al', [EmployeeController::class, 'rehire'])->name('rehire');
            Route::post('/arsivle', [EmployeeController::class, 'archive'])->name('archive');
            Route::post('/arsivden-cikar', [EmployeeController::class, 'unarchive'])->name('unarchive');
        });
    });

    // Modül 2: Organizasyon (modül kapalıysa 404, görüntüleme yetkisi yoksa 403; eylem yetkileri controller'larda)
    Route::middleware(EnsureHrmModule::class.':organizasyon')->prefix('organizasyon')->name('organizasyon.')->group(function () {
        Route::get('/', [DepartmentController::class, 'index'])->name('index');
        Route::post('/departmanlar', [DepartmentController::class, 'store'])->name('store');
        Route::get('/departmanlar/{department}/duzenle', [DepartmentController::class, 'edit'])->whereNumber('department')->name('edit');
        Route::put('/departmanlar/{department}', [DepartmentController::class, 'update'])->whereNumber('department')->name('update');
        Route::put('/departmanlar/{department}/durum', [DepartmentController::class, 'toggle'])->whereNumber('department')->name('toggle');
        Route::delete('/departmanlar/{department}', [DepartmentController::class, 'destroy'])->whereNumber('department')->name('destroy');

        Route::get('/sema', [OrganizationController::class, 'chart'])->name('sema');
        Route::get('/gecmis', [OrganizationController::class, 'history'])->name('gecmis');

        Route::prefix('liste/{type}')->whereIn('type', ['pozisyonlar', 'unvanlar', 'subeler'])->name('liste.')->group(function () {
            Route::get('/', [LookupController::class, 'index'])->name('index');
            Route::post('/', [LookupController::class, 'store'])->name('store');
            Route::put('/{id}', [LookupController::class, 'update'])->whereNumber('id')->name('update');
            Route::put('/{id}/durum', [LookupController::class, 'toggle'])->whereNumber('id')->name('toggle');
            Route::delete('/{id}', [LookupController::class, 'destroy'])->whereNumber('id')->name('destroy');
        });
    });

    // Modül 3: İzin ve Devamsızlık (kapsam ve eylem yetkileri controller'larda; kapsam dışı kayıt 404)
    Route::middleware(EnsureHrmModule::class.':izin')->prefix('izin')->name('izin.')->group(function () {
        Route::get('/', [LeaveRequestController::class, 'index'])->name('index');
        Route::get('/yeni', [LeaveRequestController::class, 'create'])->name('create');
        Route::post('/', [LeaveRequestController::class, 'store'])->name('store');
        Route::post('/talepler/{id}/onayla', [LeaveRequestController::class, 'approve'])->whereNumber('id')->name('approve');
        Route::post('/talepler/{id}/reddet', [LeaveRequestController::class, 'reject'])->whereNumber('id')->name('reject');
        Route::post('/talepler/{id}/iptal', [LeaveRequestController::class, 'cancel'])->whereNumber('id')->name('cancel');

        Route::get('/takvim', [LeaveCalendarController::class, 'index'])->name('calendar');

        Route::get('/bakiyeler', [LeaveBalanceController::class, 'index'])->name('balances.index');
        Route::get('/bakiyeler/{employee}', [LeaveBalanceController::class, 'edit'])->whereNumber('employee')->name('balances.edit');
        Route::put('/bakiyeler/{employee}', [LeaveBalanceController::class, 'update'])->whereNumber('employee')->name('balances.update');

        Route::get('/turler', [LeaveTypeController::class, 'index'])->name('types.index');
        Route::post('/turler', [LeaveTypeController::class, 'store'])->name('types.store');
        Route::get('/turler/{id}/duzenle', [LeaveTypeController::class, 'edit'])->whereNumber('id')->name('types.edit');
        Route::put('/turler/{id}', [LeaveTypeController::class, 'update'])->whereNumber('id')->name('types.update');
        Route::put('/turler/{id}/durum', [LeaveTypeController::class, 'toggle'])->whereNumber('id')->name('types.toggle');
        Route::delete('/turler/{id}', [LeaveTypeController::class, 'destroy'])->whereNumber('id')->name('types.destroy');

        Route::get('/tatiller', [HolidayController::class, 'index'])->name('holidays.index');
        Route::post('/tatiller', [HolidayController::class, 'store'])->name('holidays.store');
        Route::post('/tatiller/sabit', [HolidayController::class, 'fixed'])->name('holidays.fixed');
        Route::delete('/tatiller/{id}', [HolidayController::class, 'destroy'])->whereNumber('id')->name('holidays.destroy');

        Route::get('/devamsizlik', [AbsenceController::class, 'index'])->name('absences.index');
        Route::post('/devamsizlik', [AbsenceController::class, 'store'])->name('absences.store');
        Route::delete('/devamsizlik/{id}', [AbsenceController::class, 'destroy'])->whereNumber('id')->name('absences.destroy');
    });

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
