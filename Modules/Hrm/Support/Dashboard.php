<?php

namespace Modules\Hrm\Support;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Hrm\Models\HrmAnnouncement;
use Modules\Hrm\Models\HrmAnnouncementRead;
use Modules\Hrm\Models\HrmApplication;
use Modules\Hrm\Models\HrmJobPosting;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Models\HrmOvertimeRequest;
use Modules\Hrm\Models\HrmReview;
use Modules\Hrm\Models\HrmTimeEntry;
use Modules\Hrm\Models\HrmTraining;
use Modules\Hrm\Models\HrmTrainingParticipant;

/**
 * İK ana sayfa paneli (dashboard): giriş yapan kullanıcıya göre kartlar ve listeler.
 *
 * Kurallar:
 *  - Yalnızca açık modüllerin ve kullanıcının yetkisi olan alanların verisi gelir; kapsam (tüm personel / departman / kendisi) uygulanır.
 *  - Hassas veri yok: ücret, kimlik, izin türü ve izin gerekçesi panelde hiçbir yerde gösterilmez.
 *  - Bir bölümde hata olursa yalnızca o bölüm atlanır, ana sayfa açılmaya devam eder.
 */
class Dashboard
{
    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings) {}

    /** @return array{cards: array<int,array>, announcements: Collection, pending: Collection, onLeave: Collection, trainings: Collection, quick: array<int,array>, own: mixed} */
    public function build(int $userId): array
    {
        $own = $this->scope->own();
        $cards = [];
        $quick = [];
        $pending = collect();
        $onLeave = collect();
        $announcements = collect();
        $trainings = collect();
        $today = Carbon::today();

        $leaveOn = $this->on('izin') && $this->access->can('izin.view');

        // ── Kişisel kartlar ────────────────────────────────────────────────
        if ($own && $this->on('performans') && $this->settings->featureEnabled('performans', 'degerlendirme') && $this->access->can('performans.view')) {
            $this->guard(function () use ($own, &$cards) {
                $count = HrmReview::pendingCountFor($own->id);
                $cards[] = ['label' => 'Bekleyen Değerlendirmelerim', 'value' => (string) $count, 'hint' => 'Değerlendirmeniz gereken form', 'url' => route('hrm.performans.mine'), 'tone' => 'amber'];
            });
        }

        if ($own && $leaveOn) {
            $this->guard(function () use ($own, &$cards) {
                $types = HrmLeaveType::where('is_active', true)->orderBy('name')->get();
                $summary = LeaveCalculator::summary(collect([$own]), $types, now()->year)[$own->id] ?? [];
                $limited = $types->filter(fn ($t) => ($summary[$t->id]['entitled'] ?? null) !== null);
                $annual = $limited->first(fn ($t) => mb_stripos($t->name, 'yıllık') !== false) ?? $limited->first();
                if ($annual) {
                    $remaining = (float) ($summary[$annual->id]['remaining'] ?? 0);
                    $cards[] = ['label' => 'Kalan İzin', 'value' => $this->num($remaining).' gün', 'hint' => $annual->name, 'url' => route('hrm.izin.index'), 'tone' => 'blue'];
                }
            });

            $this->guard(function () use ($own, &$cards) {
                $count = HrmLeaveRequest::where('employee_id', $own->id)->where('status', HrmLeaveRequest::PENDING)->count();
                $cards[] = ['label' => 'Bekleyen Talebim', 'value' => (string) $count, 'hint' => 'Onay bekleyen izin talebi', 'url' => route('hrm.izin.index', ['durum' => 'pending']), 'tone' => 'amber'];
            });

            if ($this->access->can('izin.create')) {
                $quick[] = ['label' => 'Yeni İzin Talebi', 'url' => route('hrm.izin.create'), 'primary' => true];
            }
        }

        // ── Duyurular ──────────────────────────────────────────────────────
        if ($this->on('bildirim') && $this->settings->featureEnabled('bildirim', 'duyuru') && $this->access->can('bildirim.view')) {
            $this->guard(function () use ($own, $userId, &$cards, &$announcements) {
                $department = $own?->department_id;
                $query = HrmAnnouncement::query()
                    ->where('publish_at', '<=', now())
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->where(function ($q) use ($department) {
                        $q->whereNull('department_id');
                        if ($department !== null) {
                            $q->orWhere('department_id', $department);
                        }
                    });
                $announcements = (clone $query)->orderByDesc('publish_at')->orderByDesc('id')->limit(4)->get();
                $readIds = HrmAnnouncementRead::where('user_id', $userId)->pluck('announcement_id');
                $unread = (clone $query)->whereNotIn('id', $readIds)->count();
                $cards[] = ['label' => 'Okunmamış Duyuru', 'value' => (string) $unread, 'hint' => 'Size hedeflenen duyurular', 'url' => route('hrm.bildirim.index'), 'tone' => 'violet'];
            });
        }

        // ── Eğitimlerim ────────────────────────────────────────────────────
        if ($own && $this->on('egitim') && $this->access->can('egitim.view')) {
            $this->guard(function () use ($own, $today, &$cards, &$trainings) {
                $ids = HrmTrainingParticipant::where('employee_id', $own->id)->where('completed', false)->pluck('training_id');
                $trainings = HrmTraining::whereIn('id', $ids)->where('status', 'planned')->whereDate('start_date', '>=', $today)->orderBy('start_date')->limit(4)->get();
                $cards[] = ['label' => 'Eğitimlerim', 'value' => (string) HrmTraining::whereIn('id', $ids)->where('status', 'planned')->whereDate('start_date', '>=', $today)->count(), 'hint' => 'Yaklaşan eğitim', 'url' => route('hrm.egitim.mine'), 'tone' => 'green'];
            });
        }

        // ── Yönetim kartları (kapsamla sınırlı) ───────────────────────────
        if ($this->access->can('personel.view') && $this->on('personel') && $this->access->scope() !== 'self') {
            $this->guard(function () use (&$cards) {
                $cards[] = ['label' => 'Aktif Personel', 'value' => (string) $this->scope->query()->where('status', 'active')->count(), 'hint' => $this->access->scope() === 'all' ? 'Tüm firma' : 'Sorumlu olduğunuz ekip', 'url' => route('hrm.personel.index'), 'tone' => 'blue'];
            });
        }

        if ($leaveOn && $this->access->scope() !== 'self') {
            $this->guard(function () use ($own, $today, &$onLeave) {
                $onLeave = HrmLeaveRequest::with('employee:id,first_name,last_name')
                    ->whereIn('employee_id', $this->scope->query()->select('id'))
                    ->where('status', HrmLeaveRequest::APPROVED)
                    ->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)
                    ->orderBy('end_date')->limit(8)->get();
            });
            $cards[] = ['label' => 'Bugün İzinli', 'value' => (string) $onLeave->count(), 'hint' => $onLeave->isEmpty() ? 'Bugün izinli kimse yok' : 'Ekipte izinli olanlar', 'url' => route('hrm.izin.calendar'), 'tone' => 'teal'];
        }

        if ($leaveOn && $this->access->can('izin.approve')) {
            $this->guard(function () use ($own, &$cards, &$pending) {
                $query = HrmLeaveRequest::with('employee:id,first_name,last_name')
                    ->whereIn('employee_id', $this->scope->query()->select('id'))
                    ->where('status', HrmLeaveRequest::PENDING);
                if ($own && ! $this->access->isAdmin()) {
                    $query->where('employee_id', '!=', $own->id);
                }
                $pending = (clone $query)->orderBy('start_date')->limit(6)->get();
                $cards[] = ['label' => 'Onay Bekleyen İzin', 'value' => (string) (clone $query)->count(), 'hint' => 'Karar verilmesi gereken talep', 'url' => route('hrm.izin.index', ['durum' => 'pending']), 'tone' => 'amber'];
            });
        }

        if ($this->on('devam') && $this->access->can('devam.approve')) {
            $this->guard(function () use (&$cards) {
                $ids = $this->scope->query()->select('id');
                $entries = HrmTimeEntry::whereIn('employee_id', $ids)->where('status', HrmTimeEntry::PENDING)->count();
                $overtime = HrmOvertimeRequest::whereIn('employee_id', $ids)->where('status', 'pending')->count();
                $cards[] = ['label' => 'Onay Bekleyen Puantaj', 'value' => (string) ($entries + $overtime), 'hint' => 'Kayıt ve fazla mesai talebi', 'url' => route('hrm.devam.index'), 'tone' => 'rose'];
            });
        }

        if ($this->on('ise_alim') && $this->access->can('ise_alim.view') && $this->access->scope() === 'all') {
            $this->guard(function () use (&$cards) {
                $cards[] = ['label' => 'Açık İş İlanı', 'value' => (string) HrmJobPosting::where('status', 'open')->count(), 'hint' => 'Yayında olan ilan', 'url' => route('hrm.ise_alim.index'), 'tone' => 'violet'];
                $cards[] = ['label' => 'Süreçteki Aday', 'value' => (string) HrmApplication::where('outcome', 'open')->count(), 'hint' => 'Açık başvuru', 'url' => route('hrm.ise_alim.index'), 'tone' => 'green'];
            });
        }

        if ($this->on('egitim') && $this->access->can('egitim.update') && $this->access->scope() === 'all') {
            $this->guard(function () use ($today, &$cards) {
                $cards[] = ['label' => 'Planlı Eğitim', 'value' => (string) HrmTraining::where('status', 'planned')->whereDate('start_date', '>=', $today)->count(), 'hint' => 'Yaklaşan eğitimler', 'url' => route('hrm.egitim.index'), 'tone' => 'teal'];
            });
        }

        if ($this->on('personel') && $this->access->can('personel.create')) {
            $quick[] = ['label' => 'Yeni Personel', 'url' => route('hrm.personel.create'), 'primary' => false];
        }
        if ($this->on('bildirim') && $this->access->can('bildirim.create') && $this->settings->featureEnabled('bildirim', 'duyuru')) {
            $quick[] = ['label' => 'Yeni Duyuru', 'url' => route('hrm.bildirim.create'), 'primary' => false];
        }
        if ($own && $this->on('self_servis') && $this->access->can('self_servis.view')) {
            $quick[] = ['label' => 'Benim Sayfam', 'url' => route('hrm.self_servis.index'), 'primary' => false];
        }

        return compact('cards', 'announcements', 'pending', 'onLeave', 'trainings', 'quick', 'own');
    }

    private function on(string $module): bool
    {
        return $this->settings->moduleEnabled($module);
    }

    private function guard(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    }
}
