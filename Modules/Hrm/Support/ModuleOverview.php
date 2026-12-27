<?php

namespace Modules\Hrm\Support;

use Carbon\Carbon;
use Modules\Hrm\Models\HrmAbsence;
use Modules\Hrm\Models\HrmAnnouncement;
use Modules\Hrm\Models\HrmAnnouncementRead;
use Modules\Hrm\Models\HrmApiKey;
use Modules\Hrm\Models\HrmApplication;
use Modules\Hrm\Models\HrmDocument;
use Modules\Hrm\Models\HrmDocumentCategory;
use Modules\Hrm\Models\HrmEmployeeBenefit;
use Modules\Hrm\Models\HrmGoal;
use Modules\Hrm\Models\HrmImport;
use Modules\Hrm\Models\HrmInterview;
use Modules\Hrm\Models\HrmJobPosting;
use Modules\Hrm\Models\HrmReview;
use Modules\Hrm\Models\HrmReviewCycle;
use Modules\Hrm\Models\HrmSalary;
use Modules\Hrm\Models\HrmSavedReport;
use Modules\Hrm\Models\HrmWebhook;
use Modules\Hrm\Models\HrmWebhookDelivery;
use Modules\Hrm\Models\HrmBranch;
use Modules\Hrm\Models\HrmCertificate;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmHoliday;
use Modules\Hrm\Models\HrmJobTitle;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmOvertimeRequest;
use Modules\Hrm\Models\HrmPosition;
use Modules\Hrm\Models\HrmTimeEntry;
use Modules\Hrm\Models\HrmTraining;
use Modules\Hrm\Models\HrmTrainingParticipant;

/**
 * Modül "Genel Bakış" sayfalarının verisi.
 *
 * Her modül için: özet kartlar, kısa listeler, hatırlatmalar ve alt sayfalara kısayollar.
 * Kurallar (panelle aynı):
 *  - Kapsam (tüm personel / departman / kendisi) ve yetkiler uygulanır; yetkisiz bölüm hiç gelmez.
 *  - Hassas veri yok: ücret, kimlik, izin türü, izin gerekçesi ve sağlık bilgisi hiçbir özette görünmez.
 *  - Bir bölümde hata olursa yalnızca o bölüm atlanır.
 *
 * Dönüş: title, intro, quick[], cards[], sections[], reminders[], shortcuts[].
 * Kart: label, value, hint, url, tone. Bölüm: title, link [label, url]|null, rows[[text, url, meta]], empty.
 */
class ModuleOverview
{
    public const MODULES = ['personel', 'organizasyon', 'izin', 'devam', 'egitim', 'ise_alim', 'performans', 'belge', 'ucret', 'rapor', 'bildirim', 'entegrasyon'];

    private array $cards = [];

    private array $sections = [];

    private array $reminders = [];

    private array $quick = [];

    private array $shortcuts = [];

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings) {}

    public function build(string $module): array
    {
        $this->cards = $this->sections = $this->reminders = $this->quick = $this->shortcuts = [];

        $meta = match ($module) {
            'personel' => $this->personel(),
            'organizasyon' => $this->organizasyon(),
            'izin' => $this->izin(),
            'devam' => $this->devam(),
            'egitim' => $this->egitim(),
            'ise_alim' => $this->iseAlim(),
            'performans' => $this->performans(),
            'belge' => $this->belge(),
            'ucret' => $this->ucret(),
            'rapor' => $this->rapor(),
            'bildirim' => $this->duyuru(),
            'entegrasyon' => $this->entegrasyon(),
            default => abort(404),
        };

        return $meta + [
            'cards' => $this->cards,
            'sections' => $this->sections,
            'reminders' => $this->reminders,
            'quick' => $this->quick,
            'shortcuts' => $this->shortcuts,
        ];
    }

    // ── Personel ───────────────────────────────────────────────────────────
    private function personel(): array
    {
        $today = Carbon::today();
        $wide = $this->access->scope() !== 'self';

        if ($wide) {
            $this->guard(function () use ($today) {
                $q = fn () => $this->scope->query();
                $this->cards[] = $this->card('Aktif Personel', $q()->where('status', 'active')->count(), $this->access->scope() === 'all' ? 'Tüm firma' : 'Sorumlu olduğunuz ekip', route('hrm.personel.index'), 'blue');
                $this->cards[] = $this->card('Yeni Başlayan', $q()->where('status', 'active')->whereDate('hire_date', '>=', $today->copy()->subDays(30))->count(), 'Son 30 günde işe başlayan', route('hrm.personel.index'), 'green');
                $this->cards[] = $this->card('Bu Yıl Ayrılan', $q()->where('status', 'left')->whereYear('left_at', $today->year)->count(), $today->year.' yılında işten ayrılan', route('hrm.personel.index'), 'rose');
                $this->cards[] = $this->card('Departmanı Boş', $q()->where('status', 'active')->whereNull('department_id')->count(), 'Departman atanmamış personel', route('hrm.personel.index'), 'amber');
            });

            $this->guard(function () use ($today) {
                $rows = $this->scope->query()->with('jobTitle:id,name')->orderByDesc('id')->limit(6)->get()
                    ->map(fn ($e) => [$e->fullName(), route('hrm.personel.show', ['employee' => $e->id]), $e->jobTitle?->name ?? ($e->hire_date?->format('d.m.Y') ?? '')])->all();
                $this->sections[] = $this->section('Son Eklenen Personel', ['Tüm liste', route('hrm.personel.index')], $rows, 'Henüz personel kaydı yok.');
            });

            $this->guard(function () use ($today) {
                $until = $today->copy()->addDays(30);
                $rows = [];
                foreach ($this->scope->query()->where('status', 'active')->whereBetween('probation_end_date', [$today, $until])->orderBy('probation_end_date')->limit(5)->get() as $e) {
                    $rows[] = [$e->fullName().' · deneme süresi bitiyor', route('hrm.personel.show', ['employee' => $e->id]), $e->probation_end_date->format('d.m.Y')];
                }
                foreach ($this->scope->query()->where('status', 'active')->whereBetween('contract_end_date', [$today, $until])->orderBy('contract_end_date')->limit(5)->get() as $e) {
                    $rows[] = [$e->fullName().' · sözleşme bitiyor', route('hrm.personel.show', ['employee' => $e->id]), $e->contract_end_date->format('d.m.Y')];
                }
                $this->sections[] = $this->section('Yaklaşan Tarihler (30 gün)', null, $rows, 'Önümüzdeki 30 günde biten deneme süresi ya da sözleşme yok.');
            });

            if ($this->access->scope() === 'all') {
                $this->guard(function () {
                    $counts = $this->scope->query()->where('status', 'active')->whereNotNull('department_id')
                        ->selectRaw('department_id, count(*) as total')->groupBy('department_id')->orderByDesc('total')->limit(6)->get();
                    $names = HrmDepartment::whereIn('id', $counts->pluck('department_id'))->pluck('name', 'id');
                    $rows = $counts->map(fn ($c) => [$names[$c->department_id] ?? '—', route('hrm.personel.index', ['departman' => $c->department_id]), $c->total.' kişi'])->all();
                    $this->sections[] = $this->section('Departmanlara Göre Dağılım', null, $rows, 'Departman atanmış personel yok.');
                });
            }
        }

        if ($this->access->can('personel.create')) {
            $this->quick[] = ['label' => 'Yeni Personel', 'url' => route('hrm.personel.create'), 'primary' => true];
        }

        $this->shortcuts[] = ['Personel Listesi', 'Tüm personel kayıtlarını ara, filtrele ve profillerine git.', route('hrm.personel.index')];
        if ($this->access->can('personel.create')) {
            $this->shortcuts[] = ['Yeni Personel', 'Yeni bir personel kaydı oluştur.', route('hrm.personel.create')];
        }
        if ($wide) {
            $this->shortcuts[] = ['Excel/CSV İndir', 'Görebildiğin personel listesini dosya olarak indir.', route('hrm.personel.export')];
        }

        return ['title' => 'Personel', 'intro' => 'Personel kayıtlarının özeti, yaklaşan tarihler ve hızlı işlemler.'];
    }

    // ── Organizasyon ───────────────────────────────────────────────────────
    private function organizasyon(): array
    {
        $this->guard(function () {
            $this->cards[] = $this->card('Departman', HrmDepartment::where('is_active', true)->count(), 'Aktif departman', route('hrm.organizasyon.index'), 'blue');
            $this->cards[] = $this->card('Pozisyon', HrmPosition::where('is_active', true)->count(), 'Aktif pozisyon', route('hrm.organizasyon.liste.index', ['type' => 'pozisyonlar']), 'violet');
            $this->cards[] = $this->card('İş Unvanı', HrmJobTitle::where('is_active', true)->count(), 'Aktif iş unvanı', route('hrm.organizasyon.liste.index', ['type' => 'unvanlar']), 'teal');
            if ($this->settings->featureEnabled('organizasyon', 'sube')) {
                $this->cards[] = $this->card('Şube', HrmBranch::where('is_active', true)->count(), 'Aktif şube', route('hrm.organizasyon.liste.index', ['type' => 'subeler']), 'green');
            }
        });

        if ($this->access->scope() === 'all' && $this->access->can('personel.view')) {
            $this->guard(function () {
                $counts = $this->scope->query()->where('status', 'active')->whereNotNull('department_id')
                    ->selectRaw('department_id, count(*) as total')->groupBy('department_id')->orderByDesc('total')->limit(6)->get();
                $names = HrmDepartment::whereIn('id', $counts->pluck('department_id'))->pluck('name', 'id');
                $rows = $counts->map(fn ($c) => [$names[$c->department_id] ?? '—', route('hrm.organizasyon.index'), $c->total.' kişi'])->all();
                $this->sections[] = $this->section('En Kalabalık Departmanlar', ['Departmanlar', route('hrm.organizasyon.index')], $rows, 'Departman atanmış personel yok.');

                $unassigned = $this->scope->query()->where('status', 'active')->whereNull('department_id')->count();
                if ($unassigned > 0) {
                    $this->reminders[] = [$unassigned.' aktif personelin departmanı atanmamış.', route('hrm.personel.index')];
                }
            });

            $this->guard(function () {
                $empty = HrmDepartment::where('is_active', true)
                    ->whereNotIn('id', HrmEmployee::where('status', 'active')->whereNotNull('department_id')->select('department_id'))
                    ->orderBy('name')->limit(5)->get();
                foreach ($empty as $d) {
                    $this->reminders[] = [$d->name.' departmanında aktif personel yok.', route('hrm.organizasyon.index')];
                }
            });
        }

        $this->shortcuts[] = ['Departmanlar', 'Departmanları ve üst-alt ilişkilerini yönet.', route('hrm.organizasyon.index')];
        $this->shortcuts[] = ['Pozisyonlar', 'Pozisyon listesini düzenle.', route('hrm.organizasyon.liste.index', ['type' => 'pozisyonlar'])];
        $this->shortcuts[] = ['İş Unvanları', 'İş unvanı listesini düzenle.', route('hrm.organizasyon.liste.index', ['type' => 'unvanlar'])];
        if ($this->settings->featureEnabled('organizasyon', 'sube')) {
            $this->shortcuts[] = ['Şubeler', 'Şube ve lokasyonları yönet.', route('hrm.organizasyon.liste.index', ['type' => 'subeler'])];
        }
        if ($this->settings->featureEnabled('organizasyon', 'sema')) {
            $this->shortcuts[] = ['Şema', 'Organizasyon şemasını görüntüle.', route('hrm.organizasyon.sema')];
        }
        if ($this->settings->featureEnabled('organizasyon', 'gecmis')) {
            $this->shortcuts[] = ['Değişiklik Geçmişi', 'Organizasyonda yapılan değişiklikleri incele.', route('hrm.organizasyon.gecmis')];
        }

        return ['title' => 'Organizasyon', 'intro' => 'Firmanın yapısı: departmanlar, pozisyonlar, unvanlar ve şubeler.'];
    }

    // ── İzin ve Devamsızlık ────────────────────────────────────────────────
    private function izin(): array
    {
        $today = Carbon::today();
        $own = $this->scope->own();
        $wide = $this->access->scope() !== 'self';

        if ($own) {
            $this->guard(function () use ($own, $today) {
                $this->cards[] = $this->card('Bekleyen Talebim', HrmLeaveRequest::where('employee_id', $own->id)->where('status', HrmLeaveRequest::PENDING)->count(), 'Onay bekleyen izin talebi', route('hrm.izin.index', ['durum' => 'pending']), 'amber');
                $next = HrmLeaveRequest::where('employee_id', $own->id)->where('status', HrmLeaveRequest::APPROVED)->whereDate('end_date', '>=', $today)->orderBy('start_date')->first();
                $this->cards[] = $this->card('Sıradaki İznim', $next ? $next->start_date->format('d.m.Y') : '—', $next ? 'Onaylı izin' : 'Planlı onaylı izin yok', route('hrm.izin.index'), 'blue');
            });
        }

        if ($wide) {
            $this->guard(function () use ($today) {
                $ids = $this->scope->query()->select('id');
                $onLeave = HrmLeaveRequest::with('employee:id,first_name,last_name')->whereIn('employee_id', $ids)->where('status', HrmLeaveRequest::APPROVED)
                    ->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->orderBy('end_date')->limit(8)->get();
                $this->cards[] = $this->card('Bugün İzinli', $onLeave->count(), $onLeave->isEmpty() ? 'Bugün izinli kimse yok' : 'Ekipte izinli olanlar', route('hrm.izin.calendar'), 'teal');
                $this->sections[] = $this->section('Bugün İzinli Olanlar', $this->settings->featureEnabled('izin', 'takvim') ? ['Takvim', route('hrm.izin.calendar')] : null,
                    $onLeave->map(fn ($r) => [$r->employee?->fullName() ?? '—', route('hrm.izin.index'), $r->end_date->format('d.m.Y').' tarihine kadar'])->all(), 'Bugün izinli kimse yok.');

                $month = HrmLeaveRequest::whereIn('employee_id', $ids)->where('status', HrmLeaveRequest::APPROVED)
                    ->whereDate('start_date', '<=', $today->copy()->endOfMonth())->whereDate('end_date', '>=', $today->copy()->startOfMonth())->count();
                $this->cards[] = $this->card('Bu Ay Onaylı İzin', $month, 'Bu aya denk gelen onaylı talep', route('hrm.izin.index'), 'green');
            });

            if ($this->settings->featureEnabled('izin', 'devamsizlik')) {
                $this->guard(function () use ($today) {
                    $count = HrmAbsence::whereIn('employee_id', $this->scope->query()->select('id'))->whereYear('date', $today->year)->whereMonth('date', $today->month)->count();
                    $this->cards[] = $this->card('Bu Ay Devamsızlık', $count, 'Kayıtlı devamsızlık', route('hrm.izin.absences.index'), 'rose');
                });
            }
        }

        if ($this->access->can('izin.approve')) {
            $this->guard(function () use ($own) {
                $query = HrmLeaveRequest::with('employee:id,first_name,last_name')->whereIn('employee_id', $this->scope->query()->select('id'))->where('status', HrmLeaveRequest::PENDING);
                if ($own && ! $this->access->isAdmin()) {
                    $query->where('employee_id', '!=', $own->id);
                }
                $count = (clone $query)->count();
                $this->cards[] = $this->card('Onay Bekleyen', $count, 'Karar verilmesi gereken talep', route('hrm.izin.index', ['durum' => 'pending']), 'amber');
                $rows = (clone $query)->orderBy('start_date')->limit(6)->get()
                    ->map(fn ($r) => [$r->employee?->fullName() ?? '—', route('hrm.izin.index', ['durum' => 'pending']), $r->start_date->format('d.m.Y').($r->end_date->equalTo($r->start_date) ? '' : ' – '.$r->end_date->format('d.m.Y'))])->all();
                $this->sections[] = $this->section('Onay Bekleyen Talepler', ['Tümü', route('hrm.izin.index', ['durum' => 'pending'])], $rows, 'Onay bekleyen talep yok.');
                if ($count > 0) {
                    $this->reminders[] = [$count.' izin talebi kararınızı bekliyor.', route('hrm.izin.index', ['durum' => 'pending'])];
                }
            });
        }

        $this->guard(function () use ($today) {
            $rows = HrmHoliday::whereDate('date', '>=', $today)->orderBy('date')->limit(4)->get()
                ->map(fn ($h) => [$h->name, route('hrm.izin.holidays.index'), $h->date->format('d.m.Y')])->all();
            $this->sections[] = $this->section('Yaklaşan Resmi Tatiller', ['Tümü', route('hrm.izin.holidays.index')], $rows, 'Tanımlı yaklaşan resmi tatil yok.');
        });

        if ($this->access->can('izin.create')) {
            $this->quick[] = ['label' => 'Yeni İzin Talebi', 'url' => route('hrm.izin.create'), 'primary' => true];
        }

        $this->shortcuts[] = ['İzin Talepleri', 'Talepleri görüntüle, onayla ya da yeni talep oluştur.', route('hrm.izin.index')];
        if ($this->settings->featureEnabled('izin', 'takvim')) {
            $this->shortcuts[] = ['Takvim', 'Ekibin izinlerini takvimde gör.', route('hrm.izin.calendar')];
        }
        $this->shortcuts[] = ['Bakiyeler', 'İzin hak ve kalan günleri incele.', route('hrm.izin.balances.index')];
        if ($this->settings->featureEnabled('izin', 'devamsizlik')) {
            $this->shortcuts[] = ['Devamsızlık', 'Devamsızlık kayıtlarını görüntüle.', route('hrm.izin.absences.index')];
        }
        $this->shortcuts[] = ['Resmi Tatiller', 'Resmi tatil takvimini yönet.', route('hrm.izin.holidays.index')];
        if ($this->access->can('izin.update')) {
            $this->shortcuts[] = ['İzin Türleri', 'İzin türlerini ve hak kurallarını düzenle.', route('hrm.izin.types.index')];
        }

        return ['title' => 'İzin ve Devamsızlık', 'intro' => 'İzin talepleri, onay bekleyenler, ekipte kimlerin izinde olduğu ve yaklaşan tatiller.'];
    }

    // ── Devam Takibi ───────────────────────────────────────────────────────
    private function devam(): array
    {
        $today = Carbon::today();
        $own = $this->scope->own();

        if ($own && $this->access->can('devam.create')) {
            $this->guard(function () use ($own, $today) {
                $open = HrmTimeEntry::where('employee_id', $own->id)->whereNull('clock_out')->whereDate('work_date', $today)->latest('clock_in')->first();
                $this->cards[] = $this->card('Bugünkü Durumum', $open ? 'İçeride' : 'Dışarıda', $open ? $open->clock_in->format('H:i').' girişi yaptınız' : 'Açık giriş kaydınız yok', route('hrm.devam.index'), $open ? 'green' : 'blue');

                $weekMinutes = (int) HrmTimeEntry::where('employee_id', $own->id)->where('status', HrmTimeEntry::APPROVED)->whereNotNull('clock_out')
                    ->whereBetween('work_date', [$today->copy()->startOfWeek(), $today->copy()->endOfWeek()])->get()->sum(fn ($e) => $e->minutes() ?? 0);
                $this->cards[] = $this->card('Bu Hafta', intdiv($weekMinutes, 60).' sa '.($weekMinutes % 60).' dk', 'Onaylı çalışma süreniz', route('hrm.devam.timesheet'), 'teal');

                $forgotten = HrmTimeEntry::where('employee_id', $own->id)->whereNull('clock_out')->whereDate('work_date', '<', $today)->count();
                if ($forgotten > 0) {
                    $this->reminders[] = [$forgotten.' kaydınızda çıkış saati girilmemiş.', route('hrm.devam.index')];
                }
            });
        }

        if ($this->access->scope() !== 'self') {
            $this->guard(function () use ($today) {
                $ids = $this->scope->query()->select('id');
                $inside = HrmTimeEntry::with('employee:id,first_name,last_name')->whereIn('employee_id', $ids)->whereNull('clock_out')->whereDate('work_date', $today)->where('status', '!=', HrmTimeEntry::REJECTED)->orderBy('clock_in')->limit(8)->get();
                $this->cards[] = $this->card('Şu An İçeride', $inside->count(), 'Bugün giriş yapıp çıkmayanlar', route('hrm.devam.index'), 'green');
                $this->sections[] = $this->section('Bugün İçeride Olanlar', null,
                    $inside->map(fn ($e) => [$e->employee?->fullName() ?? '—', route('hrm.devam.index'), $e->clock_in->format('H:i').' girişi'])->all(), 'Şu an içeride kayıtlı kimse yok.');
            });
        }

        if ($this->access->can('devam.approve')) {
            $this->guard(function () {
                $ids = $this->scope->query()->select('id');
                $entries = HrmTimeEntry::with('employee:id,first_name,last_name')->whereIn('employee_id', $ids)->where('status', HrmTimeEntry::PENDING);
                $entryCount = (clone $entries)->count();
                $overtime = $this->settings->featureEnabled('devam', 'fazla_mesai') ? HrmOvertimeRequest::whereIn('employee_id', $ids)->where('status', 'pending')->count() : 0;
                $this->cards[] = $this->card('Onay Bekleyen Kayıt', $entryCount, 'Giriş / çıkış kaydı', route('hrm.devam.index'), 'amber');
                if ($this->settings->featureEnabled('devam', 'fazla_mesai')) {
                    $this->cards[] = $this->card('Bekleyen Fazla Mesai', $overtime, 'Karar bekleyen talep', route('hrm.devam.overtime.index'), 'rose');
                }
                $rows = (clone $entries)->orderBy('work_date')->limit(6)->get()
                    ->map(fn ($e) => [$e->employee?->fullName() ?? '—', route('hrm.devam.index'), $e->work_date->format('d.m.Y')])->all();
                $this->sections[] = $this->section('Onay Bekleyen Kayıtlar', ['Giriş / Çıkış', route('hrm.devam.index')], $rows, 'Onay bekleyen kayıt yok.');
                if ($entryCount + $overtime > 0) {
                    $this->reminders[] = [($entryCount + $overtime).' kayıt ve talep kararınızı bekliyor.', route('hrm.devam.index')];
                }
            });
        }

        $this->shortcuts[] = ['Giriş / Çıkış', 'Giriş-çıkış yap, kayıtlarını gör ya da düzelt.', route('hrm.devam.index')];
        if ($this->settings->featureEnabled('devam', 'fazla_mesai')) {
            $this->shortcuts[] = ['Fazla Mesai', 'Fazla mesai taleplerini görüntüle.', route('hrm.devam.overtime.index')];
        }
        if ($this->settings->featureEnabled('devam', 'puantaj')) {
            $this->shortcuts[] = ['Puantaj', 'Aylık çalışma sürelerini incele.', route('hrm.devam.timesheet')];
        }
        if ($this->access->can('devam.update') && ($this->access->isAdmin() || $this->access->scope() === 'all')) {
            $this->shortcuts[] = ['Çalışma Düzenleri', 'Mesai saatlerini ve atamaları yönet.', route('hrm.devam.schedules.index')];
        }

        return ['title' => 'Devam Takibi', 'intro' => 'Giriş-çıkış durumu, onay bekleyen kayıtlar ve çalışma süreleri.'];
    }

    // ── Eğitim ─────────────────────────────────────────────────────────────
    private function egitim(): array
    {
        $today = Carbon::today();
        $own = $this->scope->own();
        $manager = $this->access->can('egitim.update') && $this->access->scope() === 'all';

        if ($own) {
            $this->guard(function () use ($own, $today) {
                $ids = HrmTrainingParticipant::where('employee_id', $own->id)->where('completed', false)->pluck('training_id');
                $upcoming = HrmTraining::whereIn('id', $ids)->where('status', 'planned')->whereDate('start_date', '>=', $today);
                $this->cards[] = $this->card('Eğitimlerim', (clone $upcoming)->count(), 'Yaklaşan eğitiminiz', route('hrm.egitim.mine'), 'green');
                $this->cards[] = $this->card('Tamamladıklarım', HrmTrainingParticipant::where('employee_id', $own->id)->where('completed', true)->count(), 'Tamamlanan eğitim', route('hrm.egitim.mine'), 'blue');
                $rows = (clone $upcoming)->orderBy('start_date')->limit(5)->get()->map(fn ($t) => [$t->title, route('hrm.egitim.show', ['id' => $t->id]), $t->start_date->format('d.m.Y')])->all();
                $this->sections[] = $this->section('Yaklaşan Eğitimlerim', ['Eğitim Geçmişim', route('hrm.egitim.mine')], $rows, 'Yaklaşan eğitiminiz yok.');
            });
        }

        if ($manager) {
            $this->guard(function () use ($today) {
                $planned = HrmTraining::where('status', 'planned')->whereDate('start_date', '>=', $today);
                $this->cards[] = $this->card('Planlı Eğitim', (clone $planned)->count(), 'Yaklaşan eğitimler', route('hrm.egitim.index'), 'teal');
                $this->cards[] = $this->card('Bu Ay Tamamlanan', HrmTraining::where('status', 'completed')->whereYear('start_date', $today->year)->whereMonth('start_date', $today->month)->count(), 'Bu ay yapılan eğitim', route('hrm.egitim.index'), 'green');
                $rows = (clone $planned)->orderBy('start_date')->limit(6)->get()->map(fn ($t) => [$t->title, route('hrm.egitim.show', ['id' => $t->id]), $t->start_date->format('d.m.Y')])->all();
                $this->sections[] = $this->section('Yaklaşan Eğitimler', ['Eğitimler', route('hrm.egitim.index')], $rows, 'Planlı eğitim yok.');
            });
        }

        if ($this->settings->featureEnabled('egitim', 'sertifika') && ($own || $manager)) {
            $this->guard(function () use ($own, $manager, $today) {
                $query = HrmCertificate::whereNull('superseded_at')->whereBetween('valid_until', [$today, $today->copy()->addDays(30)]);
                if (! $manager) {
                    $query->where('employee_id', $own->id);
                }
                $count = $query->count();
                $this->cards[] = $this->card('Süresi Dolacak Sertifika', $count, 'Önümüzdeki 30 gün', route('hrm.egitim.certificates'), 'amber');
                if ($count > 0) {
                    $this->reminders[] = [$count.' sertifikanın geçerlilik süresi 30 gün içinde doluyor.', route('hrm.egitim.certificates')];
                }
            });
        }

        if ($this->access->can('egitim.create')) {
            $this->quick[] = ['label' => 'Yeni Eğitim', 'url' => route('hrm.egitim.create'), 'primary' => true];
        }

        $this->shortcuts[] = ['Eğitimler', 'Planlı ve tamamlanan eğitimleri gör.', route('hrm.egitim.index')];
        $this->shortcuts[] = ['Takvim', 'Eğitimleri takvimde gör.', route('hrm.egitim.calendar')];
        $this->shortcuts[] = ['Eğitim Geçmişim', 'Katıldığın ve tamamladığın eğitimler.', route('hrm.egitim.mine')];
        if ($this->settings->featureEnabled('egitim', 'sertifika')) {
            $this->shortcuts[] = ['Sertifikalar', 'Sertifikaları ve geçerlilik tarihlerini gör.', route('hrm.egitim.certificates')];
        }
        $this->shortcuts[] = ['Rapor', 'Eğitim katılım ve tamamlama raporu.', route('hrm.egitim.report')];

        return ['title' => 'Eğitim', 'intro' => 'Yaklaşan eğitimler, tamamlananlar ve sertifika hatırlatmaları.'];
    }

    // ── İşe Alım ───────────────────────────────────────────────────────────
    private function iseAlim(): array
    {
        $wide = $this->access->scope() === 'all' || $this->access->isAdmin();

        if ($wide) {
            $this->guard(function () {
                $open = HrmApplication::where('outcome', 'open');
                $this->cards[] = $this->card('Açık İlan', HrmJobPosting::where('status', 'open')->count(), 'Yayında olan ilan', route('hrm.ise_alim.postings.index'), 'violet');
                $this->cards[] = $this->card('Süreçteki Aday', (clone $open)->count(), 'Açık başvuru', route('hrm.ise_alim.index'), 'green');
                $this->cards[] = $this->card('Yeni Başvuru', HrmApplication::whereDate('applied_at', '>=', Carbon::today()->subDays(7))->count(), 'Son 7 günde gelen', route('hrm.ise_alim.index'), 'blue');
                $this->cards[] = $this->card('Teklif Aşamasında', (clone $open)->where('stage', 'teklif')->count(), 'Yanıt bekleyen teklif dahil', route('hrm.ise_alim.index'), 'amber');
            });

            $this->guard(function () {
                $stages = HrmApplication::where('outcome', 'open')->selectRaw('stage, count(*) as total')->groupBy('stage')->pluck('total', 'stage');
                $rows = [];
                foreach (HrmApplication::STAGES as $key => $label) {
                    $rows[] = [$label, route('hrm.ise_alim.index'), ($stages[$key] ?? 0).' aday'];
                }
                $this->sections[] = $this->section('Aşamalara Göre Adaylar', ['Başvurular', route('hrm.ise_alim.index')], $rows, '');
            });

            if ($this->settings->featureEnabled('ise_alim', 'gorusme')) {
                $this->guard(function () {
                    $rows = HrmInterview::with('application.candidate:id,first_name,last_name')->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->limit(6)->get()
                        ->map(fn ($i) => [trim(($i->application?->candidate?->first_name ?? '').' '.($i->application?->candidate?->last_name ?? '')) ?: '—', route('hrm.ise_alim.interviews.index'), $i->scheduled_at->format('d.m.Y H:i')])->all();
                    $this->sections[] = $this->section('Yaklaşan Görüşmeler', ['Görüşmeler', route('hrm.ise_alim.interviews.index')], $rows, 'Planlı görüşme yok.');
                });
            }

            $this->guard(function () {
                $expired = HrmJobPosting::where('status', 'open')->whereNotNull('deadline')->whereDate('deadline', '<', Carbon::today())->count();
                if ($expired > 0) {
                    $this->reminders[] = [$expired.' açık ilanın son başvuru tarihi geçmiş.', route('hrm.ise_alim.postings.index')];
                }
            });
        }

        if ($this->access->can('ise_alim.create')) {
            $this->quick[] = ['label' => 'Yeni İlan', 'url' => route('hrm.ise_alim.postings.create'), 'primary' => true];
        }

        $this->shortcuts[] = ['Başvurular', 'Başvuruları aşamalara göre izle.', route('hrm.ise_alim.index')];
        $this->shortcuts[] = ['İlanlar', 'İş ilanlarını oluştur ve yönet.', route('hrm.ise_alim.postings.index')];
        $this->shortcuts[] = ['Adaylar', 'Aday havuzunu ve aday kartlarını gör.', route('hrm.ise_alim.candidates.index')];
        if ($this->settings->featureEnabled('ise_alim', 'gorusme')) {
            $this->shortcuts[] = ['Görüşmeler', 'Planlı ve geçmiş görüşmeler.', route('hrm.ise_alim.interviews.index')];
        }
        if ($this->settings->featureEnabled('ise_alim', 'raporlar')) {
            $this->shortcuts[] = ['Raporlar', 'İşe alım süreç raporları.', route('hrm.ise_alim.reports')];
        }
        if ($this->access->can('ise_alim.delete')) {
            $this->shortcuts[] = ['Saklama', 'Aday verisi saklama süresi ve silme.', route('hrm.ise_alim.retention')];
        }

        return ['title' => 'İşe Alım ve Aday Takibi', 'intro' => 'Açık ilanlar, süreçteki adaylar ve yaklaşan görüşmeler.'];
    }

    // ── Performans ─────────────────────────────────────────────────────────
    private function performans(): array
    {
        $own = $this->scope->own();
        $manage = $this->access->can('performans.update') && ($this->access->isAdmin() || $this->access->scope() === 'all');
        $evaluation = $this->settings->featureEnabled('performans', 'degerlendirme');

        if ($evaluation) {
            $this->guard(function () use ($own, $manage) {
                $cycles = HrmReviewCycle::where('status', 'open')->orderBy('end_date')->limit(4)->get();
                $this->cards[] = $this->card('Açık Dönem', $cycles->count(), $cycles->isEmpty() ? 'Açık değerlendirme dönemi yok' : 'Devam eden değerlendirme', route('hrm.performans.cycles'), 'violet');
                $this->sections[] = $this->section('Açık Değerlendirme Dönemleri', ['Dönemler', route('hrm.performans.cycles')],
                    $cycles->map(fn ($c) => [$c->name, route('hrm.performans.cycles'), $c->end_date->format('d.m.Y').' tarihine kadar'])->all(), 'Açık değerlendirme dönemi yok.');

                if ($own) {
                    $pending = HrmReview::where('reviewer_id', $own->id)->where('status', 'pending')->whereIn('cycle_id', HrmReviewCycle::where('status', 'open')->select('id'))->count();
                    $this->cards[] = $this->card('Bekleyen Değerlendirmem', $pending, 'Doldurmanız gereken form', route('hrm.performans.mine'), 'amber');
                    if ($pending > 0) {
                        $this->reminders[] = [$pending.' değerlendirme formu sizi bekliyor.', route('hrm.performans.mine')];
                    }
                }

                if ($manage) {
                    $ids = HrmReviewCycle::where('status', 'open')->select('id');
                    $total = HrmReview::whereIn('cycle_id', $ids)->count();
                    $done = HrmReview::whereIn('cycle_id', $ids)->where('status', 'submitted')->count();
                    $this->cards[] = $this->card('Tamamlanan Form', $total > 0 ? $done.' / '.$total : '—', 'Açık dönemlerde gönderilen', route('hrm.performans.report'), 'green');
                }
            });
        }

        if ($this->settings->featureEnabled('performans', 'hedef')) {
            $this->guard(function () use ($own) {
                if ($own) {
                    $this->cards[] = $this->card('Aktif Hedefim', HrmGoal::where('employee_id', $own->id)->where('status', 'active')->count(), 'Devam eden hedef', route('hrm.performans.goals.index'), 'blue');
                }
                if ($this->access->can('performans.approve')) {
                    $query = HrmGoal::where('status', 'pending')->where(function ($q) {
                        $q->whereIn('employee_id', $this->scope->query()->select('id'));
                        if ($this->access->scope() === 'all') {
                            $q->orWhere('scope_type', 'department');
                        }
                    });
                    $count = (clone $query)->count();
                    $this->cards[] = $this->card('Onay Bekleyen Hedef', $count, 'Karar bekleyen hedef', route('hrm.performans.goals.index'), 'rose');
                    if ($count > 0) {
                        $this->reminders[] = [$count.' hedef onayınızı bekliyor.', route('hrm.performans.goals.index')];
                    }
                }
            });
        }

        $this->shortcuts[] = ['Hedefler', 'Bireysel ve departman hedefleri.', route('hrm.performans.goals.index')];
        if ($evaluation) {
            $this->shortcuts[] = ['Değerlendirmelerim', 'Doldurman gereken değerlendirmeler.', route('hrm.performans.mine')];
            $this->shortcuts[] = ['Rapor ve Sonuçlar', 'Dönem sonuçları ve raporlar.', route('hrm.performans.report')];
            $this->shortcuts[] = ['Dönemler', 'Değerlendirme dönemlerini yönet.', route('hrm.performans.cycles')];
            if ($manage) {
                $this->shortcuts[] = ['Formlar', 'Değerlendirme formlarını düzenle.', route('hrm.performans.forms')];
            }
        }
        if ($this->settings->featureEnabled('performans', 'geri_bildirim')) {
            $this->shortcuts[] = ['Geri Bildirim', 'Geri bildirim ve bire bir görüşme notları.', route('hrm.performans.feedback.index')];
        }

        return ['title' => 'Performans Yönetimi', 'intro' => 'Açık değerlendirme dönemleri, bekleyen formlar ve hedef onayları. Puan ve yorum bu sayfada gösterilmez.'];
    }

    // ── Belge Yönetimi ─────────────────────────────────────────────────────
    private function belge(): array
    {
        $today = Carbon::today();
        $validity = $this->settings->featureEnabled('belge', 'gecerlilik');

        $docs = function () {
            $query = HrmDocument::where('is_current', true)->whereIn('employee_id', $this->scope->query()->select('id'));
            if (! $this->access->can('alan.hassas_belge')) {
                $query->whereNotIn('category_id', HrmDocumentCategory::where('is_sensitive', true)->select('id'));
            }

            return $query;
        };

        $this->guard(function () use ($docs, $today, $validity) {
            $this->cards[] = $this->card('Güncel Belge', $docs()->count(), 'Görebildiğiniz belge', route('hrm.belge.index'), 'blue');
            if ($validity) {
                $soon = $docs()->whereBetween('expires_at', [$today, $today->copy()->addDays(30)])->count();
                $past = $docs()->whereDate('expires_at', '<', $today)->count();
                $this->cards[] = $this->card('Süresi Dolacak', $soon, 'Önümüzdeki 30 gün', route('hrm.belge.index'), 'amber');
                $this->cards[] = $this->card('Süresi Geçmiş', $past, 'Yenilenmesi gereken belge', route('hrm.belge.index'), 'rose');
                if ($soon + $past > 0) {
                    $this->reminders[] = [($soon + $past).' belgenin geçerliliği doldu ya da 30 gün içinde dolacak.', route('hrm.belge.index')];
                }
                $rows = $docs()->with('employee:id,first_name,last_name')->whereBetween('expires_at', [$today, $today->copy()->addDays(30)])->orderBy('expires_at')->limit(6)->get()
                    ->map(fn ($d) => [$d->title.($d->employee ? ' · '.$d->employee->fullName() : ''), route('hrm.belge.show', ['id' => $d->id]), $d->expires_at->format('d.m.Y')])->all();
                $this->sections[] = $this->section('Süresi Dolacak Belgeler', ['Belgeler', route('hrm.belge.index')], $rows, 'Önümüzdeki 30 günde süresi dolacak belge yok.');
            }
            $rows = $docs()->with('employee:id,first_name,last_name')->orderByDesc('id')->limit(5)->get()
                ->map(fn ($d) => [$d->title.($d->employee ? ' · '.$d->employee->fullName() : ''), route('hrm.belge.show', ['id' => $d->id]), $d->created_at->format('d.m.Y')])->all();
            $this->sections[] = $this->section('Son Yüklenenler', ['Belgeler', route('hrm.belge.index')], $rows, 'Henüz belge yüklenmemiş.');
        });

        if ($this->access->can('belge.create')) {
            $this->quick[] = ['label' => 'Belge Yükle', 'url' => route('hrm.belge.create'), 'primary' => true];
        }

        $this->shortcuts[] = ['Belgeler', 'Personel belgelerini ara ve görüntüle.', route('hrm.belge.index')];
        if ($this->access->can('belge.update')) {
            $this->shortcuts[] = ['Kategoriler', 'Belge kategorilerini düzenle.', route('hrm.belge.categories.index')];
        }
        if ($this->settings->featureEnabled('belge', 'erisim_gecmisi') && $this->access->can('denetim.view')) {
            $this->shortcuts[] = ['Erişim Geçmişi', 'Belgeleri kimin indirdiğini incele.', route('hrm.belge.access-log')];
        }

        return ['title' => 'Belge Yönetimi', 'intro' => 'Belge sayısı, geçerlilik takibi ve son yüklenenler. Hassas kategorideki belgeler yetkisizlere gösterilmez.'];
    }

    // ── Ücret ve Yan Haklar ────────────────────────────────────────────────
    // Bu sayfada hiçbir tutar, ad ya da kişi bazlı ücret bilgisi gösterilmez; yalnızca sayılar.
    private function ucret(): array
    {
        $wide = $this->access->scope() === 'all' || $this->access->isAdmin();
        $today = Carbon::today();

        if ($this->settings->featureEnabled('ucret', 'degisiklik_onayi') && $this->access->can('ucret.approve')) {
            $this->guard(function () {
                $count = HrmSalary::whereIn('employee_id', $this->scope->query()->select('id'))->where('status', 'pending')->count();
                $this->cards[] = $this->card('Onay Bekleyen', $count, 'Karar bekleyen ücret değişikliği', route('hrm.ucret.approvals'), 'amber');
                if ($count > 0) {
                    $this->reminders[] = [$count.' ücret değişikliği onayınızı bekliyor.', route('hrm.ucret.approvals')];
                }
            });
        }

        if ($wide) {
            $this->guard(function () use ($today) {
                $this->cards[] = $this->card('Yaklaşan Değişiklik', HrmSalary::where('status', 'approved')->whereBetween('effective_date', [$today, $today->copy()->addDays(30)])->count(), 'Önümüzdeki 30 günde yürürlüğe girecek', route('hrm.ucret.index'), 'blue');
                if ($this->settings->featureEnabled('ucret', 'yan_haklar')) {
                    $this->cards[] = $this->card('Aktif Yan Hak', HrmEmployeeBenefit::where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))->count(), 'Tanımlı yan hak kaydı', route('hrm.ucret.index'), 'teal');
                }
            });
        }

        $this->shortcuts[] = ['Ücretler', 'Ücret kayıtlarını görüntüle.', route('hrm.ucret.index')];
        if ($this->settings->featureEnabled('ucret', 'degisiklik_onayi') && $this->access->can('ucret.approve')) {
            $this->shortcuts[] = ['Onay Bekleyenler', 'Ücret değişikliği taleplerine karar ver.', route('hrm.ucret.approvals')];
        }
        if ($this->settings->featureEnabled('ucret', 'planlama') && $wide) {
            $this->shortcuts[] = ['Planlama', 'Ücret bantları ve bütçe planlaması.', route('hrm.ucret.planning')];
        }
        if ($this->settings->featureEnabled('ucret', 'yan_haklar') && $this->access->can('ucret.update')) {
            $this->shortcuts[] = ['Yan Hak Türleri', 'Yan hak türlerini düzenle.', route('hrm.ucret.types.index')];
        }

        return ['title' => 'Ücret ve Yan Haklar', 'intro' => 'Onay bekleyen değişiklikler ve yaklaşan düzenlemeler. Güvenlik gereği bu sayfada tutar gösterilmez.'];
    }

    // ── Raporlama ──────────────────────────────────────────────────────────
    private function rapor(): array
    {
        $custom = $this->settings->featureEnabled('rapor', 'ozel_rapor');

        if ($custom) {
            $this->guard(function () {
                $userId = (int) auth('web')->id();
                $query = HrmSavedReport::query();
                if (! $this->access->isAdmin()) {
                    $query->where('created_by_user_id', $userId);
                }
                $this->cards[] = $this->card('Kayıtlı Rapor', (clone $query)->count(), $this->access->isAdmin() ? 'Firmadaki kayıtlı rapor' : 'Sizin kayıtlı raporlarınız', route('hrm.rapor.custom'), 'blue');
                $this->cards[] = $this->card('Otomatik Gönderim', (clone $query)->where('schedule', '!=', 'none')->count(), 'Zamanlanmış rapor', route('hrm.rapor.custom'), 'teal');
                $rows = (clone $query)->orderByDesc('id')->limit(6)->get()->map(fn ($r) => [$r->name, route('hrm.rapor.saved', ['id' => $r->id]), $r->created_at->format('d.m.Y')])->all();
                $this->sections[] = $this->section('Kayıtlı Raporlar', ['Tümü', route('hrm.rapor.custom')], $rows, 'Henüz kayıtlı rapor yok.');
            });
        }

        $this->shortcuts[] = ['Standart Raporlar', 'Personel, izin, devam ve diğer alanlar için hazır raporlar.', route('hrm.rapor.index')];
        if ($custom) {
            $this->shortcuts[] = ['Özel ve Kayıtlı Raporlar', 'Kendi raporunu oluştur, kaydet ve zamanla.', route('hrm.rapor.custom')];
            if ($this->access->can('rapor.create')) {
                $this->quick[] = ['label' => 'Yeni Özel Rapor', 'url' => route('hrm.rapor.custom'), 'primary' => true];
            }
        }

        return ['title' => 'Raporlama ve Analitik', 'intro' => 'Hazır raporlar ve kayıtlı özel raporlarınız. Raporlar yetkinize ve personel kapsamınıza göre çalışır.'];
    }

    // ── Duyuru ─────────────────────────────────────────────────────────────
    private function duyuru(): array
    {
        $own = $this->scope->own();
        $userId = (int) auth('web')->id();

        $this->guard(function () use ($own, $userId) {
            $department = $own?->department_id;
            $visible = HrmAnnouncement::query()
                ->where('publish_at', '<=', now())
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(function ($q) use ($department) {
                    $q->whereNull('department_id');
                    if ($department !== null) {
                        $q->orWhere('department_id', $department);
                    }
                });
            $readIds = HrmAnnouncementRead::where('user_id', $userId)->pluck('announcement_id');
            $unread = (clone $visible)->whereNotIn('id', $readIds)->count();
            $this->cards[] = $this->card('Okunmamış Duyuru', $unread, 'Size hedeflenen', route('hrm.bildirim.index'), 'violet');
            $this->cards[] = $this->card('Yayındaki Duyuru', (clone $visible)->count(), 'Şu an geçerli', route('hrm.bildirim.index'), 'blue');
            if ($unread > 0) {
                $this->reminders[] = [$unread.' duyuruyu henüz okumadınız.', route('hrm.bildirim.index')];
            }
            $rows = (clone $visible)->orderByDesc('publish_at')->orderByDesc('id')->limit(6)->get()
                ->map(fn ($a) => [$a->title, route('hrm.bildirim.show', ['id' => $a->id]), $a->publish_at->format('d.m.Y')])->all();
            $this->sections[] = $this->section('Son Duyurular', ['Tümü', route('hrm.bildirim.index')], $rows, 'Yayında duyuru yok.');
        });

        if ($this->access->can('bildirim.create')) {
            $this->guard(function () {
                $this->cards[] = $this->card('Planlı Duyuru', HrmAnnouncement::where('publish_at', '>', now())->count(), 'Yayın zamanı gelmemiş', route('hrm.bildirim.manage'), 'amber');
                $this->cards[] = $this->card('Süresi Dolan', HrmAnnouncement::whereNotNull('expires_at')->where('expires_at', '<=', now())->count(), 'Yayından kalkmış', route('hrm.bildirim.manage'), 'rose');
            });
            $this->quick[] = ['label' => 'Yeni Duyuru', 'url' => route('hrm.bildirim.create'), 'primary' => true];
        }

        $this->shortcuts[] = ['Duyurular', 'Size hedeflenen duyuruları oku.', route('hrm.bildirim.index')];
        if ($this->access->can('bildirim.create')) {
            $this->shortcuts[] = ['Duyuru Yönetimi', 'Duyuru oluştur, zamanla ve düzenle.', route('hrm.bildirim.manage')];
        }

        return ['title' => 'Duyuru', 'intro' => 'Size hedeflenen duyurular, okunmamışlar ve (yetkiniz varsa) planlı duyurular.'];
    }

    // ── Entegrasyon ve Veri ────────────────────────────────────────────────
    private function entegrasyon(): array
    {
        $today = Carbon::today();
        $manageApi = $this->settings->featureEnabled('entegrasyon', 'api') && $this->access->can('entegrasyon.update');

        $this->guard(function () {
            $this->cards[] = $this->card('Önizleme Bekleyen', HrmImport::where('status', 'uploaded')->count(), 'Uygulanmamış içe aktarma', route('hrm.entegrasyon.index'), 'amber');
            $rows = HrmImport::orderByDesc('id')->limit(5)->get()
                ->map(fn ($i) => [$i->file_name, route('hrm.entegrasyon.show', ['id' => $i->id]), (HrmImport::STATUS_LABELS[$i->status] ?? $i->status).' · '.$i->created_at->format('d.m.Y')])->all();
            $this->sections[] = $this->section('Son İçe Aktarmalar', ['İçe Aktarma', route('hrm.entegrasyon.index')], $rows, 'Henüz içe aktarma yapılmamış.');
        });

        if ($manageApi) {
            $this->guard(function () use ($today) {
                $keys = HrmApiKey::whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
                $this->cards[] = $this->card('Aktif API Anahtarı', (clone $keys)->count(), 'Süresi dolmamış, iptal edilmemiş', route('hrm.entegrasyon.api'), 'blue');
                $this->cards[] = $this->card('Aktif Webhook', HrmWebhook::where('is_active', true)->count(), 'Olay bildirimi alan adres', route('hrm.entegrasyon.webhooks'), 'teal');
                $this->cards[] = $this->card('Başarısız Teslim', HrmWebhookDelivery::where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count(), 'Son 7 gün', route('hrm.entegrasyon.webhooks'), 'rose');

                foreach ((clone $keys)->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(14))->orderBy('expires_at')->limit(5)->get() as $k) {
                    $this->reminders[] = ['“'.$k->name.'” API anahtarının süresi '.$k->expires_at->format('d.m.Y').' tarihinde doluyor.', route('hrm.entegrasyon.api')];
                }
                foreach (HrmWebhook::where('is_active', false)->whereNotNull('disabled_reason')->limit(5)->get() as $w) {
                    $this->reminders[] = ['“'.$w->name.'” webhook adresi otomatik kapatıldı.', route('hrm.entegrasyon.webhooks')];
                }
            });
        }

        $this->shortcuts[] = ['İçe Aktarma', 'Excel/CSV ile toplu personel ekle ya da güncelle.', route('hrm.entegrasyon.index')];
        if ($this->settings->featureEnabled('entegrasyon', 'disa_aktar') && $this->access->can('entegrasyon.export')) {
            $this->shortcuts[] = ['Dışa Aktarma', 'Verileri dosya olarak indir.', route('hrm.entegrasyon.export')];
        }
        if ($manageApi) {
            $this->shortcuts[] = ['API Anahtarları', 'Salt-okunur API anahtarlarını yönet.', route('hrm.entegrasyon.api')];
            $this->shortcuts[] = ['Webhook’lar', 'Olay bildirim adreslerini yönet.', route('hrm.entegrasyon.webhooks')];
        }

        return ['title' => 'Entegrasyon ve Veri', 'intro' => 'İçe aktarmalar, API anahtarları ve webhook durumu. Anahtar ve gizli değerler bu sayfada gösterilmez.'];
    }

    // ── Yardımcılar ────────────────────────────────────────────────────────
    private function card(string $label, int|string $value, string $hint, string $url, string $tone): array
    {
        return ['label' => $label, 'value' => (string) $value, 'hint' => $hint, 'url' => $url, 'tone' => $tone];
    }

    private function section(string $title, ?array $link, array $rows, string $empty): array
    {
        return ['title' => $title, 'link' => $link, 'rows' => $rows, 'empty' => $empty];
    }

    private function guard(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
