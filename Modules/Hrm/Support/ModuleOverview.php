<?php

namespace Modules\Hrm\Support;

use Carbon\Carbon;
use Modules\Hrm\Models\HrmAbsence;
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
    public const MODULES = ['personel', 'organizasyon', 'izin', 'devam', 'egitim'];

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
