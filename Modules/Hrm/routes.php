<?php

use Illuminate\Support\Facades\Route;
use Modules\Hrm\Http\Controllers\AbsenceController;
use Modules\Hrm\Http\Controllers\AnnouncementController;
use Modules\Hrm\Http\Controllers\BenefitController;
use Modules\Hrm\Http\Controllers\DepartmentController;
use Modules\Hrm\Http\Controllers\DocumentCategoryController;
use Modules\Hrm\Http\Controllers\DocumentController;
use Modules\Hrm\Http\Controllers\EmployeeController;
use Modules\Hrm\Http\Controllers\HolidayController;
use Modules\Hrm\Http\Controllers\HomeController;
use Modules\Hrm\Http\Controllers\LeaveBalanceController;
use Modules\Hrm\Http\Controllers\LeaveCalendarController;
use Modules\Hrm\Http\Controllers\LeaveRequestController;
use Modules\Hrm\Http\Controllers\LeaveTypeController;
use Modules\Hrm\Http\Controllers\LookupController;
use Modules\Hrm\Http\Controllers\ApplicationController;
use Modules\Hrm\Http\Controllers\CandidateController;
use Modules\Hrm\Http\Controllers\CertificateController;
use Modules\Hrm\Http\Controllers\FeedbackController;
use Modules\Hrm\Http\Controllers\GoalController;
use Modules\Hrm\Http\Controllers\OrganizationController;
use Modules\Hrm\Http\Controllers\OverviewController;
use Modules\Hrm\Http\Controllers\PerformanceReportController;
use Modules\Hrm\Http\Controllers\ReportController;
use Modules\Hrm\Http\Controllers\ReviewController;
use Modules\Hrm\Http\Controllers\TrainingController;
use Modules\Hrm\Http\Controllers\TrainingReportController;
use Modules\Hrm\Http\Controllers\TrainingSurveyController;
use Modules\Hrm\Http\Controllers\PostingController;
use Modules\Hrm\Http\Controllers\RecruitmentReportController;
use Modules\Hrm\Http\Controllers\OvertimeController;
use Modules\Hrm\Http\Controllers\ScheduleController;
use Modules\Hrm\Http\Controllers\TimeController;
use Modules\Hrm\Http\Controllers\TimesheetController;
use Modules\Hrm\Http\Controllers\ProcessController;
use Modules\Hrm\Http\Controllers\RoleController;
use Modules\Hrm\Http\Controllers\SalaryController;
use Modules\Hrm\Http\Controllers\ApiKeyController;
use Modules\Hrm\Http\Controllers\DataExportController;
use Modules\Hrm\Http\Controllers\WebhookController;
use Modules\Hrm\Http\Controllers\ImportController;
use Modules\Hrm\Http\Controllers\SalaryPlanningController;
use Modules\Hrm\Http\Controllers\SelfServiceController;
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
    Route::get('/hakkinda', [HomeController::class, 'about'])->name('about');

    // Henüz geliştirilmemiş modüllerin geçici sayfası; modül hazır oldukça kendi rotalarıyla yer değiştirir
    Route::get('/modul/{module}', [HomeController::class, 'module'])->middleware(EnsureHrmModule::class)->name('module');

    // Modül 1: Personel (kapsam ve alan yetkileri controller'da; kapsam dışı kayıt 404)
    Route::middleware(EnsureHrmModule::class.':personel')->prefix('personel')->name('personel.')->group(function () {
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'personel')->name('overview');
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
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'organizasyon')->name('overview');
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
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'izin')->name('overview');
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

    // Modül 4: Çalışma Süresi ve Devam Takibi (kapsam ve eylem yetkileri controller'larda; kapsam dışı kayıt 404)
    Route::middleware(EnsureHrmModule::class.':devam')->prefix('devam')->name('devam.')->group(function () {
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'devam')->name('overview');
        Route::get('/', [TimeController::class, 'index'])->name('index');
        Route::post('/giris', [TimeController::class, 'clockIn'])->name('clock-in');
        Route::post('/cikis', [TimeController::class, 'clockOut'])->name('clock-out');
        Route::post('/kayitlar', [TimeController::class, 'store'])->name('entries.store');
        Route::get('/kayitlar/{id}/duzenle', [TimeController::class, 'edit'])->whereNumber('id')->name('entries.edit');
        Route::put('/kayitlar/{id}', [TimeController::class, 'update'])->whereNumber('id')->name('entries.update');
        Route::post('/kayitlar/{id}/onayla', [TimeController::class, 'approve'])->whereNumber('id')->name('entries.approve');
        Route::post('/kayitlar/{id}/reddet', [TimeController::class, 'reject'])->whereNumber('id')->name('entries.reject');

        Route::get('/duzenler', [ScheduleController::class, 'index'])->name('schedules.index');
        Route::post('/duzenler', [ScheduleController::class, 'store'])->name('schedules.store');
        Route::post('/duzenler/atama', [ScheduleController::class, 'assign'])->name('schedules.assign');
        Route::delete('/duzenler/atama/{id}', [ScheduleController::class, 'unassign'])->whereNumber('id')->name('schedules.unassign');
        Route::put('/duzenler/{id}', [ScheduleController::class, 'update'])->whereNumber('id')->name('schedules.update');
        Route::put('/duzenler/{id}/varsayilan', [ScheduleController::class, 'makeDefault'])->whereNumber('id')->name('schedules.default');
        Route::put('/duzenler/{id}/durum', [ScheduleController::class, 'toggle'])->whereNumber('id')->name('schedules.toggle');

        Route::get('/fazla-mesai', [OvertimeController::class, 'index'])->name('overtime.index');
        Route::post('/fazla-mesai', [OvertimeController::class, 'store'])->name('overtime.store');
        Route::post('/fazla-mesai/{id}/onayla', [OvertimeController::class, 'approve'])->whereNumber('id')->name('overtime.approve');
        Route::post('/fazla-mesai/{id}/reddet', [OvertimeController::class, 'reject'])->whereNumber('id')->name('overtime.reject');

        Route::get('/puantaj', [TimesheetController::class, 'index'])->name('timesheet');
        Route::get('/puantaj/disa-aktar', [TimesheetController::class, 'export'])->name('timesheet.export');
    });

    // Modül 5: İşe Alım ve Aday Takibi (eylem yetkileri controller'larda; kayıt yoksa 404)
    Route::middleware(EnsureHrmModule::class.':ise_alim')->prefix('ise-alim')->name('ise_alim.')->group(function () {
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'ise_alim')->name('overview');
        Route::get('/', [ApplicationController::class, 'index'])->name('index');

        Route::get('/ilanlar', [PostingController::class, 'index'])->name('postings.index');
        Route::get('/ilanlar/yeni', [PostingController::class, 'create'])->name('postings.create');
        Route::post('/ilanlar', [PostingController::class, 'store'])->name('postings.store');
        Route::get('/ilanlar/{id}/duzenle', [PostingController::class, 'edit'])->whereNumber('id')->name('postings.edit');
        Route::put('/ilanlar/{id}', [PostingController::class, 'update'])->whereNumber('id')->name('postings.update');
        Route::put('/ilanlar/{id}/durum', [PostingController::class, 'setStatus'])->whereNumber('id')->name('postings.status');
        Route::delete('/ilanlar/{id}', [PostingController::class, 'destroy'])->whereNumber('id')->name('postings.destroy');

        Route::get('/adaylar', [CandidateController::class, 'index'])->name('candidates.index');
        Route::get('/adaylar/yeni', [CandidateController::class, 'create'])->name('candidates.create');
        Route::post('/adaylar', [CandidateController::class, 'store'])->name('candidates.store');
        Route::get('/adaylar/{id}', [CandidateController::class, 'show'])->whereNumber('id')->name('candidates.show');
        Route::get('/adaylar/{id}/duzenle', [CandidateController::class, 'edit'])->whereNumber('id')->name('candidates.edit');
        Route::put('/adaylar/{id}', [CandidateController::class, 'update'])->whereNumber('id')->name('candidates.update');
        Route::delete('/adaylar/{id}', [CandidateController::class, 'destroy'])->whereNumber('id')->name('candidates.destroy');
        Route::post('/adaylar/{id}/dosya', [CandidateController::class, 'upload'])->whereNumber('id')->name('candidates.upload');
        Route::get('/adaylar/{id}/dosya/{fileId}', [CandidateController::class, 'download'])->whereNumber(['id', 'fileId'])->name('candidates.download');
        Route::delete('/adaylar/{id}/dosya/{fileId}', [CandidateController::class, 'deleteFile'])->whereNumber(['id', 'fileId'])->name('candidates.file-delete');
        Route::post('/adaylar/{id}/yonlendir', [CandidateController::class, 'redirectToPosting'])->whereNumber('id')->name('candidates.redirect');
        Route::post('/adaylar/{id}/basvuru', [ApplicationController::class, 'store'])->whereNumber('id')->name('applications.store');
        Route::post('/adaylar/{id}/anonimlestir', [CandidateController::class, 'anonymize'])->whereNumber('id')->name('candidates.anonymize');
        Route::post('/adaylar/{id}/saklama-uzat', [CandidateController::class, 'extend'])->whereNumber('id')->name('candidates.extend');

        Route::get('/saklama', [CandidateController::class, 'retention'])->name('retention');
        Route::put('/saklama', [CandidateController::class, 'setRetention'])->name('retention.set');
        Route::post('/saklama/anonimlestir', [CandidateController::class, 'anonymizeDue'])->name('retention.anonymize');

        Route::post('/basvurular/{id}/asama', [ApplicationController::class, 'move'])->whereNumber('id')->name('applications.move');
        Route::post('/basvurular/{id}/olumsuz', [ApplicationController::class, 'reject'])->whereNumber('id')->name('applications.reject');
        Route::post('/basvurular/{id}/vazgec', [ApplicationController::class, 'withdraw'])->whereNumber('id')->name('applications.withdraw');
        Route::post('/basvurular/{id}/yeniden-ac', [ApplicationController::class, 'reopen'])->whereNumber('id')->name('applications.reopen');
        Route::put('/basvurular/{id}/teklif', [ApplicationController::class, 'offer'])->whereNumber('id')->name('applications.offer');
        Route::post('/basvurular/{id}/ise-al', [ApplicationController::class, 'hire'])->whereNumber('id')->name('applications.hire');
        Route::post('/basvurular/{id}/gorusme', [ApplicationController::class, 'storeInterview'])->whereNumber('id')->name('interviews.store');

        Route::get('/gorusmeler', [ApplicationController::class, 'interviews'])->name('interviews.index');
        Route::put('/gorusmeler/{id}', [ApplicationController::class, 'updateInterview'])->whereNumber('id')->name('interviews.update');
        Route::delete('/gorusmeler/{id}', [ApplicationController::class, 'destroyInterview'])->whereNumber('id')->name('interviews.destroy');

        Route::get('/rapor', [RecruitmentReportController::class, 'index'])->name('reports');
        Route::get('/rapor/disa-aktar', [RecruitmentReportController::class, 'export'])->name('reports.export');
    });

    // Modül 8: Performans Yönetimi (eylem yetkileri ve kapsam controller'larda; kapsam dışı kayıt 404)
    Route::middleware(EnsureHrmModule::class.':performans')->prefix('performans')->name('performans.')->group(function () {
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'performans')->name('overview');
        Route::get('/', [ReviewController::class, 'home'])->name('index');

        Route::get('/hedefler', [GoalController::class, 'index'])->name('goals.index');
        Route::get('/hedefler/yeni', [GoalController::class, 'create'])->name('goals.create');
        Route::post('/hedefler', [GoalController::class, 'store'])->name('goals.store');
        Route::get('/hedefler/{id}', [GoalController::class, 'show'])->whereNumber('id')->name('goals.show');
        Route::post('/hedefler/{id}/ilerleme', [GoalController::class, 'progress'])->whereNumber('id')->name('goals.progress');
        Route::post('/hedefler/{id}/tamamla', [GoalController::class, 'complete'])->whereNumber('id')->name('goals.complete');
        Route::post('/hedefler/{id}/iptal', [GoalController::class, 'cancel'])->whereNumber('id')->name('goals.cancel');
        Route::post('/hedefler/{id}/onayla', [GoalController::class, 'approve'])->whereNumber('id')->name('goals.approve');
        Route::post('/hedefler/{id}/reddet', [GoalController::class, 'reject'])->whereNumber('id')->name('goals.reject');

        Route::get('/geri-bildirim', [FeedbackController::class, 'index'])->name('feedback.index');
        Route::post('/geri-bildirim', [FeedbackController::class, 'store'])->name('feedback.store');
        Route::delete('/geri-bildirim/{id}', [FeedbackController::class, 'destroy'])->whereNumber('id')->name('feedback.destroy');

        Route::get('/donemler', [ReviewController::class, 'cycles'])->name('cycles');
        Route::post('/donemler', [ReviewController::class, 'storeCycle'])->name('cycles.store');
        Route::get('/donemler/{id}', [ReviewController::class, 'cycleShow'])->whereNumber('id')->name('cycles.show');
        Route::post('/donemler/{id}/ac', [ReviewController::class, 'openCycle'])->whereNumber('id')->name('cycles.open');
        Route::post('/donemler/{id}/kapat', [ReviewController::class, 'closeCycle'])->whereNumber('id')->name('cycles.close');
        Route::post('/donemler/{id}/atama', [ReviewController::class, 'assign'])->whereNumber('id')->name('cycles.assign');

        Route::get('/formlar', [ReviewController::class, 'forms'])->name('forms');
        Route::post('/formlar', [ReviewController::class, 'storeForm'])->name('forms.store');
        Route::post('/formlar/{id}/madde', [ReviewController::class, 'addItems'])->whereNumber('id')->name('forms.items');
        Route::put('/formlar/{id}/durum', [ReviewController::class, 'toggleForm'])->whereNumber('id')->name('forms.toggle');

        Route::get('/degerlendirmelerim', [ReviewController::class, 'mine'])->name('mine');
        Route::get('/degerlendirmelerim/{id}', [ReviewController::class, 'fill'])->whereNumber('id')->name('fill');
        Route::post('/degerlendirmelerim/{id}', [ReviewController::class, 'submit'])->whereNumber('id')->name('submit');

        Route::get('/rapor', [PerformanceReportController::class, 'report'])->name('report');
        Route::get('/rapor/disa-aktar', [PerformanceReportController::class, 'export'])->name('report.export');
        Route::get('/sonuc/{cycleId}/{employeeId}', [PerformanceReportController::class, 'result'])->whereNumber(['cycleId', 'employeeId'])->name('result');
        Route::put('/gorunurluk', [PerformanceReportController::class, 'setVisibility'])->name('visibility');
    });

    // Modül 9: Eğitim ve Gelişim (eylem yetkileri ve kapsam controller'larda; kapsam dışı kayıt 404)
    Route::middleware(EnsureHrmModule::class.':egitim')->prefix('egitim')->name('egitim.')->group(function () {
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'egitim')->name('overview');
        Route::get('/', [TrainingController::class, 'index'])->name('index');
        Route::get('/takvim', [TrainingController::class, 'calendar'])->name('calendar');
        Route::get('/benim', [TrainingController::class, 'mine'])->name('mine');
        Route::get('/personel/{employeeId}', [TrainingController::class, 'history'])->whereNumber('employeeId')->name('history');
        Route::get('/yeni', [TrainingController::class, 'create'])->name('create');
        Route::post('/', [TrainingController::class, 'store'])->name('store');
        Route::post('/kategoriler', [TrainingController::class, 'storeCategory'])->name('categories.store');
        Route::delete('/kategoriler/{id}', [TrainingController::class, 'destroyCategory'])->whereNumber('id')->name('categories.destroy');

        Route::get('/rapor', [TrainingReportController::class, 'report'])->name('report');
        Route::get('/rapor/disa-aktar', [TrainingReportController::class, 'export'])->name('report.export');

        Route::get('/sertifikalar', [CertificateController::class, 'index'])->name('certificates');
        Route::post('/sertifikalar', [CertificateController::class, 'store'])->name('certificates.store');
        Route::put('/sertifikalar/ayar', [CertificateController::class, 'setReminderDays'])->name('certificates.setting');
        Route::get('/sertifikalar/{id}/dosya', [CertificateController::class, 'download'])->whereNumber('id')->name('certificates.download');
        Route::delete('/sertifikalar/{id}', [CertificateController::class, 'destroy'])->whereNumber('id')->name('certificates.destroy');

        Route::get('/{id}', [TrainingController::class, 'show'])->whereNumber('id')->name('show');
        Route::get('/{id}/duzenle', [TrainingController::class, 'edit'])->whereNumber('id')->name('edit');
        Route::put('/{id}', [TrainingController::class, 'update'])->whereNumber('id')->name('update');
        Route::put('/{id}/durum', [TrainingController::class, 'setStatus'])->whereNumber('id')->name('status');
        Route::delete('/{id}', [TrainingController::class, 'destroy'])->whereNumber('id')->name('destroy');
        Route::post('/{id}/katilimci', [TrainingController::class, 'assign'])->whereNumber('id')->name('assign');
        Route::put('/{id}/katilimci/{participantId}', [TrainingController::class, 'updateParticipant'])->whereNumber(['id', 'participantId'])->name('participants.update');
        Route::delete('/{id}/katilimci/{participantId}', [TrainingController::class, 'removeParticipant'])->whereNumber(['id', 'participantId'])->name('participants.destroy');
        Route::post('/{id}/belge', [TrainingController::class, 'upload'])->whereNumber('id')->name('files.store');
        Route::get('/{id}/belge/{fileId}', [TrainingController::class, 'download'])->whereNumber(['id', 'fileId'])->name('files.download');
        Route::delete('/{id}/belge/{fileId}', [TrainingController::class, 'deleteFile'])->whereNumber(['id', 'fileId'])->name('files.destroy');
        Route::post('/{id}/anket', [TrainingSurveyController::class, 'submit'])->whereNumber('id')->name('survey');
    });

    // Modül 12: Raporlama ve Analitik (yetki, kapsam ve kaynak erişimi controller ve ReportEngine'de)
    Route::middleware(EnsureHrmModule::class.':rapor')->prefix('rapor')->name('rapor.')->group(function () {
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'rapor')->name('overview');
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/disa-aktar', [ReportController::class, 'export'])->name('export');
        Route::get('/ozel', [ReportController::class, 'custom'])->name('custom');
        Route::get('/ozel/disa-aktar', [ReportController::class, 'customExport'])->name('custom.export');
        Route::post('/ozel', [ReportController::class, 'store'])->name('store');
        Route::get('/kayitli/{id}', [ReportController::class, 'saved'])->whereNumber('id')->name('saved');
        Route::get('/kayitli/{id}/disa-aktar', [ReportController::class, 'savedExport'])->whereNumber('id')->name('saved.export');
        Route::put('/kayitli/{id}/gonderim', [ReportController::class, 'schedule'])->whereNumber('id')->name('schedule');
        Route::delete('/kayitli/{id}', [ReportController::class, 'destroy'])->whereNumber('id')->name('destroy');
    });

    // Modül 15: Entegrasyon ve Veri Yönetimi (yetki ve özellik denetimi controller'da)
    Route::middleware(EnsureHrmModule::class.':entegrasyon')->prefix('entegrasyon')->name('entegrasyon.')->group(function () {
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'entegrasyon')->name('overview');
        Route::get('/', [ImportController::class, 'index'])->name('index');
        Route::get('/sablon', [ImportController::class, 'template'])->name('template');
        Route::post('/ice-aktar', [ImportController::class, 'upload'])->name('upload');
        Route::get('/ice-aktar/{id}', [ImportController::class, 'show'])->whereNumber('id')->name('show');
        Route::put('/ice-aktar/{id}', [ImportController::class, 'update'])->whereNumber('id')->name('update');
        Route::post('/ice-aktar/{id}/uygula', [ImportController::class, 'apply'])->whereNumber('id')->name('apply');
        Route::get('/ice-aktar/{id}/hatalar', [ImportController::class, 'errors'])->whereNumber('id')->name('errors');
        Route::delete('/ice-aktar/{id}', [ImportController::class, 'destroy'])->whereNumber('id')->name('destroy');
        Route::get('/api', [ApiKeyController::class, 'index'])->name('api');
        Route::post('/api', [ApiKeyController::class, 'store'])->name('api.store');
        Route::delete('/api/{id}', [ApiKeyController::class, 'revoke'])->whereNumber('id')->name('api.revoke');
        Route::get('/webhooklar', [WebhookController::class, 'index'])->name('webhooks');
        Route::post('/webhooklar', [WebhookController::class, 'store'])->name('webhooks.store');
        Route::put('/webhooklar/{id}/durum', [WebhookController::class, 'toggle'])->whereNumber('id')->name('webhooks.toggle');
        Route::post('/webhooklar/{id}/test', [WebhookController::class, 'test'])->whereNumber('id')->name('webhooks.test');
        Route::delete('/webhooklar/{id}', [WebhookController::class, 'destroy'])->whereNumber('id')->name('webhooks.destroy');
        Route::get('/disa-aktar', [DataExportController::class, 'index'])->name('export');
        Route::get('/disa-aktar/{tur}', [DataExportController::class, 'download'])->where('tur', 'personel|izin|departman|pozisyon')->name('export.download');
    });

    // Modül 6: İşe Başlama ve İşten Ayrılma (kapsam controller'da; kapsam dışı süreç 404)
    Route::middleware(EnsureHrmModule::class.':surecler')->prefix('surecler')->name('surecler.')->group(function () {
        Route::get('/', [ProcessController::class, 'index'])->name('index');
        Route::get('/yeni', [ProcessController::class, 'create'])->name('create');
        Route::post('/', [ProcessController::class, 'store'])->name('store');

        Route::get('/sablonlar', [ProcessController::class, 'templates'])->name('templates');
        Route::post('/sablonlar', [ProcessController::class, 'storeTemplate'])->name('templates.store');
        Route::put('/sablonlar/{id}', [ProcessController::class, 'updateTemplate'])->whereNumber('id')->name('templates.update');
        Route::put('/sablonlar/{id}/durum', [ProcessController::class, 'toggleTemplate'])->whereNumber('id')->name('templates.toggle');
        Route::delete('/sablonlar/{id}', [ProcessController::class, 'destroyTemplate'])->whereNumber('id')->name('templates.destroy');

        Route::prefix('{id}')->whereNumber('id')->group(function () {
            Route::get('/', [ProcessController::class, 'show'])->name('show');
            Route::put('/', [ProcessController::class, 'update'])->name('update');
            Route::post('/tamamla', [ProcessController::class, 'complete'])->name('complete');
            Route::post('/iptal', [ProcessController::class, 'cancel'])->name('cancel');
            Route::delete('/', [ProcessController::class, 'destroy'])->name('destroy');

            Route::post('/gorevler', [ProcessController::class, 'addTask'])->name('tasks.store');
            Route::put('/gorevler/{task}', [ProcessController::class, 'toggleTask'])->whereNumber('task')->name('tasks.toggle');
            Route::delete('/gorevler/{task}', [ProcessController::class, 'destroyTask'])->whereNumber('task')->name('tasks.destroy');

            Route::post('/zimmetler', [ProcessController::class, 'addAsset'])->name('assets.store');
            Route::put('/zimmetler/{asset}', [ProcessController::class, 'toggleAsset'])->whereNumber('asset')->name('assets.toggle');
            Route::delete('/zimmetler/{asset}', [ProcessController::class, 'destroyAsset'])->whereNumber('asset')->name('assets.destroy');
        });
    });

    // Modül 7: Belge Yönetimi (kapsam ve hassas belge kuralları controller'da; yetkisiz/kapsam dışı belge 404)
    Route::middleware(EnsureHrmModule::class.':belge')->prefix('belge')->name('belge.')->group(function () {
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'belge')->name('overview');
        Route::get('/', [DocumentController::class, 'index'])->name('index');
        Route::get('/yeni', [DocumentController::class, 'create'])->name('create');
        Route::post('/', [DocumentController::class, 'store'])->name('store');
        Route::get('/erisim-gecmisi', [DocumentController::class, 'accessLog'])->name('access-log');

        Route::get('/kategoriler', [DocumentCategoryController::class, 'index'])->name('categories.index');
        Route::post('/kategoriler', [DocumentCategoryController::class, 'store'])->name('categories.store');
        Route::put('/kategoriler/{id}', [DocumentCategoryController::class, 'update'])->whereNumber('id')->name('categories.update');
        Route::put('/kategoriler/{id}/durum', [DocumentCategoryController::class, 'toggle'])->whereNumber('id')->name('categories.toggle');
        Route::delete('/kategoriler/{id}', [DocumentCategoryController::class, 'destroy'])->whereNumber('id')->name('categories.destroy');

        Route::get('/{id}', [DocumentController::class, 'show'])->whereNumber('id')->name('show');
        Route::get('/{id}/indir', [DocumentController::class, 'download'])->whereNumber('id')->name('download');
        Route::get('/{id}/duzenle', [DocumentController::class, 'edit'])->whereNumber('id')->name('edit');
        Route::put('/{id}', [DocumentController::class, 'update'])->whereNumber('id')->name('update');
        Route::post('/{id}/surum', [DocumentController::class, 'newVersion'])->whereNumber('id')->name('version');
        Route::delete('/{id}', [DocumentController::class, 'destroy'])->whereNumber('id')->name('destroy');
    });

    // Modül 10: Ücret ve Yan Haklar (her ekran modül yetkisi + "ücret bilgilerini görme" alan yetkisi ister)
    Route::middleware(EnsureHrmModule::class.':ucret')->prefix('ucret')->name('ucret.')->group(function () {
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'ucret')->name('overview');
        Route::get('/', [SalaryController::class, 'index'])->name('index');
        Route::get('/disa-aktar', [SalaryController::class, 'export'])->name('export');
        Route::get('/onaylar', [SalaryController::class, 'approvals'])->name('approvals');
        Route::post('/kayitlar/{id}/onayla', [SalaryController::class, 'approve'])->whereNumber('id')->name('approve');
        Route::post('/kayitlar/{id}/reddet', [SalaryController::class, 'reject'])->whereNumber('id')->name('reject');

        Route::get('/planlama', [SalaryPlanningController::class, 'index'])->name('planning');
        Route::put('/planlama/pozisyon/{position}', [SalaryPlanningController::class, 'saveBand'])->whereNumber('position')->name('planning.band');
        Route::put('/planlama/departman/{department}', [SalaryPlanningController::class, 'saveBudget'])->whereNumber('department')->name('planning.budget');

        Route::get('/yan-hak-turleri', [BenefitController::class, 'types'])->name('types.index');
        Route::post('/yan-hak-turleri', [BenefitController::class, 'typeStore'])->name('types.store');
        Route::put('/yan-hak-turleri/{id}/durum', [BenefitController::class, 'typeToggle'])->whereNumber('id')->name('types.toggle');
        Route::delete('/yan-hak-turleri/{id}', [BenefitController::class, 'typeDestroy'])->whereNumber('id')->name('types.destroy');
        Route::put('/yan-haklar/{id}/bitir', [BenefitController::class, 'end'])->whereNumber('id')->name('benefits.end');
        Route::delete('/yan-haklar/{id}', [BenefitController::class, 'destroy'])->whereNumber('id')->name('benefits.destroy');

        Route::get('/personel/{employee}', [SalaryController::class, 'show'])->whereNumber('employee')->name('show');
        Route::post('/personel/{employee}', [SalaryController::class, 'store'])->whereNumber('employee')->name('store');
        Route::post('/personel/{employee}/yan-haklar', [BenefitController::class, 'store'])->whereNumber('employee')->name('benefits.store');
    });

    // Modül 13: Duyuru (okuma bildirim.view; yönetim bildirim.create/update/delete). Yetki ve rota adları eski anahtarla (bildirim) kalır.
    // Eski adres (/ik/bildirim...) kayıtlı bağlantılar ve eski bildirimler bozulmasın diye yeni adrese yönlenir.
    Route::get('bildirim/{rest?}', fn (\Illuminate\Http\Request $request, ?string $rest = null) => redirect(
        '/ik/duyuru'.($rest !== null && $rest !== '' ? '/'.$rest : '').($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301
    ))->where('rest', '.*');
    Route::middleware(EnsureHrmModule::class.':bildirim')->prefix('duyuru')->name('bildirim.')->group(function () {
        Route::get('/genel-bakis', [OverviewController::class, 'show'])->defaults('module', 'bildirim')->name('overview');
        Route::get('/', [AnnouncementController::class, 'index'])->name('index');
        Route::get('/yonet', [AnnouncementController::class, 'manage'])->name('manage');
        Route::get('/yeni', [AnnouncementController::class, 'create'])->name('create');
        Route::post('/', [AnnouncementController::class, 'store'])->name('store');
        Route::get('/{id}', [AnnouncementController::class, 'show'])->whereNumber('id')->name('show');
        Route::get('/{id}/gorsel', [AnnouncementController::class, 'image'])->whereNumber('id')->name('image');
        Route::get('/{id}/duzenle', [AnnouncementController::class, 'edit'])->whereNumber('id')->name('edit');
        Route::put('/{id}', [AnnouncementController::class, 'update'])->whereNumber('id')->name('update');
        Route::delete('/{id}', [AnnouncementController::class, 'destroy'])->whereNumber('id')->name('destroy');
    });

    // Modül 11: Self servis (yalnızca kendi kaydı; yönetici ekranı yönettiği ekiple sınırlı)
    Route::middleware(EnsureHrmModule::class.':self_servis')->prefix('self_servis')->name('self_servis.')->group(function () {
        Route::get('/', [SelfServiceController::class, 'index'])->name('index');
        Route::get('/fotograf', [SelfServiceController::class, 'photo'])->name('photo');
        Route::get('/bilgilerim', [SelfServiceController::class, 'edit'])->name('edit');
        Route::put('/bilgilerim', [SelfServiceController::class, 'update'])->name('update');
        Route::get('/belge/{id}/indir', [SelfServiceController::class, 'download'])->whereNumber('id')->name('download');
        Route::get('/ekip', [SelfServiceController::class, 'team'])->name('team');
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
