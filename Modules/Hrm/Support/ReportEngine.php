<?php

namespace Modules\Hrm\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Hrm\Models\HrmApplication;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmGoal;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmReview;
use Modules\Hrm\Models\HrmTraining;
use Modules\Hrm\Models\HrmTrainingParticipant;

/**
 * Rapor motoru: standart ve özel raporlar aynı hesabı kullanır.
 *
 *  - Kaynak (personel, izin, devam, ise_alim, performans, egitim) → ölçü (sayı, gün, saat…) → isteğe bağlı gruplama.
 *  - Her zaman kullanıcının kendi yetkisi ve personel kapsamıyla çalışır: bir rapor, başkasının göremediği veriyi göstermez.
 *  - Ücret, kimlik numarası, belge içeriği ve sağlık bilgisi hiçbir raporda yer almaz.
 *  - Değerlendirme puanı yalnızca yönetim düzeyinde (performans.update + tüm kapsam) kullanılabilir; sonuç görünürlüğü ayarını delmez.
 *  - İşe alım yalnızca tüm kapsama sahip kullanıcıya açıktır (adaylar personel kapsamına bağlı değil).
 */
final class ReportEngine
{
    public const MAX_ROWS = 50;

    /** ölçü: [etiket, sum|avg, birim] */
    public const SOURCES = [
        'personel' => [
            'label' => 'Personel', 'module' => 'personel',
            'measures' => ['headcount' => ['Toplam personel', 'sum', 'kişi'], 'active' => ['Aktif personel', 'sum', 'kişi'], 'left' => ['İşten ayrılan', 'sum', 'kişi'], 'hired' => ['Yeni işe başlayan', 'sum', 'kişi']],
            'groups' => ['department' => 'Departman', 'position' => 'Pozisyon', 'employment_type' => 'Çalışma türü', 'status' => 'Durum', 'month' => 'Ay'],
        ],
        'izin' => [
            'label' => 'İzin', 'module' => 'izin',
            'measures' => ['days' => ['Kullanılan izin', 'sum', 'gün'], 'count' => ['İzin talebi sayısı', 'sum', 'talep']],
            'groups' => ['leave_type' => 'İzin türü', 'department' => 'Departman', 'position' => 'Pozisyon', 'employee' => 'Personel', 'month' => 'Ay'],
        ],
        'devam' => [
            'label' => 'Devam', 'module' => 'devam',
            'measures' => ['worked_hours' => ['Çalışma süresi', 'sum', 'saat'], 'late_minutes' => ['Geç kalma', 'sum', 'dk'], 'overtime_hours' => ['Fazla mesai', 'sum', 'saat'], 'absent_days' => ['Devamsızlık', 'sum', 'gün']],
            'groups' => ['department' => 'Departman', 'position' => 'Pozisyon', 'employee' => 'Personel', 'month' => 'Ay'],
        ],
        'ise_alim' => [
            'label' => 'İşe alım', 'module' => 'ise_alim',
            'measures' => ['applications' => ['Başvuru sayısı', 'sum', 'başvuru'], 'hired' => ['İşe alınan', 'sum', 'kişi'], 'avg_days' => ['Ortalama işe alım süresi', 'avg', 'gün']],
            'groups' => ['posting' => 'İlan / pozisyon', 'source' => 'Başvuru kaynağı', 'outcome' => 'Sonuç', 'department' => 'Departman', 'month' => 'Ay'],
        ],
        'performans' => [
            'label' => 'Performans', 'module' => 'performans',
            'measures' => ['goals' => ['Hedef sayısı', 'sum', 'hedef'], 'goal_rate' => ['Hedef gerçekleşme', 'avg', '%'], 'review_score' => ['Değerlendirme puanı', 'avg', 'puan']],
            'groups' => ['department' => 'Departman', 'position' => 'Pozisyon', 'employee' => 'Personel', 'status' => 'Hedef durumu', 'month' => 'Ay'],
        ],
        'egitim' => [
            'label' => 'Eğitim', 'module' => 'egitim',
            'measures' => ['assigned' => ['Atanan katılım', 'sum', 'kişi'], 'completed' => ['Tamamlayan', 'sum', 'kişi'], 'hours' => ['Tamamlanan eğitim süresi', 'sum', 'saat']],
            'groups' => ['category' => 'Eğitim kategorisi', 'training' => 'Eğitim', 'department' => 'Departman', 'position' => 'Pozisyon', 'employee' => 'Personel', 'month' => 'Ay'],
        ],
    ];

    public function __construct(private EmployeeAccess $scope, private HrmAccess $access) {}

    public function seesAll(): bool
    {
        return $this->access->isAdmin() || $this->access->scope() === 'all';
    }

    public function manage(): bool
    {
        return $this->access->can('performans.update') && $this->seesAll();
    }

    /** Kullanıcının kullanabildiği kaynaklar: modül açık + <modül>.view yetkisi. */
    public function sources(): array
    {
        $out = [];
        foreach (self::SOURCES as $key => $def) {
            if (! $this->access->can($def['module'].'.view')) {
                continue;
            }
            if ($key === 'ise_alim' && ! $this->seesAll()) {
                continue;
            }
            $out[$key] = $def;
        }

        return $out;
    }

    /** Kaynağın bu kullanıcıya açık ölçüleri. */
    public function measures(string $source): array
    {
        $measures = self::SOURCES[$source]['measures'] ?? [];
        if ($source === 'performans' && ! $this->manage()) {
            unset($measures['review_score']);
        }

        return $measures;
    }

    public function allowed(string $source, ?string $group, string $measure): bool
    {
        return array_key_exists($source, $this->sources()) && array_key_exists($measure, $this->measures($source))
            && ($group === null || $group === 'none' || array_key_exists($group, self::SOURCES[$source]['groups']));
    }

    /**
     * @return array{rows: list<array{label:string,value:float|int,pct:int}>, total: float|int|null, label: string, unit: string, truncated: bool}
     */
    public function run(string $source, ?string $group, string $measure, Carbon $from, Carbon $to, ?int $departmentId = null, ?int $positionId = null): array
    {
        abort_unless($this->allowed($source, $group, $measure), 403);
        $group = $group === 'none' ? null : $group;
        [$label, $type, $unit] = self::SOURCES[$source]['measures'][$measure];

        $facts = $this->facts($source, $measure, $from->copy()->startOfDay(), $to->copy()->endOfDay(), $departmentId, $positionId);

        $agg = [];
        foreach ($facts as $f) {
            $key = $group === null ? 'Toplam' : (string) ($f['dims'][$group] ?? 'Belirtilmemiş');
            $agg[$key]['s'] = ($agg[$key]['s'] ?? 0) + $f['v'];
            $agg[$key]['n'] = ($agg[$key]['n'] ?? 0) + 1;
        }

        $rows = [];
        foreach ($agg as $k => $a) {
            $rows[] = ['label' => $k, 'value' => $this->num($type === 'avg' ? $a['s'] / $a['n'] : $a['s'])];
        }
        $group === 'month' ? usort($rows, fn ($x, $y) => strcmp($x['label'], $y['label'])) : usort($rows, fn ($x, $y) => $y['value'] <=> $x['value'] ?: strcmp($x['label'], $y['label']));

        $truncated = count($rows) > self::MAX_ROWS;
        $rows = array_slice($rows, 0, self::MAX_ROWS);
        $max = max(array_merge([0], array_column($rows, 'value')));
        foreach ($rows as &$r) {
            $r['pct'] = $max > 0 ? (int) round($r['value'] / $max * 100) : 0;
        }
        unset($r);

        $sum = $facts->sum('v');
        $total = $facts->isEmpty() ? ($type === 'avg' ? null : 0) : $this->num($type === 'avg' ? $sum / $facts->count() : $sum);

        return ['rows' => $rows, 'total' => $total, 'label' => $label, 'unit' => $unit, 'truncated' => $truncated];
    }

    // ── Olgular (fact) ──

    private function facts(string $source, string $measure, Carbon $from, Carbon $to, ?int $dept, ?int $pos): Collection
    {
        return match ($source) {
            'personel' => $this->personel($measure, $from, $to, $dept, $pos),
            'izin' => $this->izin($measure, $from, $to, $dept, $pos),
            'devam' => $this->devam($measure, $from, $to, $dept, $pos),
            'ise_alim' => $this->iseAlim($measure, $from, $to, $dept, $pos),
            'performans' => $this->performans($measure, $from, $to, $dept, $pos),
            'egitim' => $this->egitim($measure, $from, $to, $dept, $pos),
        };
    }

    private function personel(string $measure, Carbon $from, Carbon $to, ?int $dept, ?int $pos): Collection
    {
        $emps = $this->employees($dept, $pos)->get();

        $emps = match ($measure) {
            'active' => $emps->filter(fn ($e) => $e->status === HrmEmployee::STATUS_ACTIVE),
            'left' => $emps->filter(fn ($e) => $e->left_at !== null && $e->left_at->between($from, $to)),
            'hired' => $emps->filter(fn ($e) => $e->hire_date !== null && $e->hire_date->between($from, $to)),
            default => $emps,
        };

        return $emps->map(fn ($e) => ['dims' => $this->dims($e) + ['month' => $this->monthOf($measure === 'left' ? $e->left_at : $e->hire_date)], 'v' => 1])->values();
    }

    private function izin(string $measure, Carbon $from, Carbon $to, ?int $dept, ?int $pos): Collection
    {
        $emps = $this->employees($dept, $pos)->get()->keyBy('id');
        $requests = HrmLeaveRequest::with('type:id,name')->where('status', HrmLeaveRequest::APPROVED)->whereIn('employee_id', $emps->keys())
            ->whereBetween('start_date', [$from->toDateString(), $to->toDateString()])->limit(20000)->get();

        return $requests->map(fn ($r) => ['dims' => $this->dims($emps[$r->employee_id]) + ['leave_type' => $r->type?->name ?? 'Belirtilmemiş', 'month' => $this->monthOf($r->start_date)],
            'v' => $measure === 'count' ? 1 : (float) $r->days])->values();
    }

    private function devam(string $measure, Carbon $from, Carbon $to, ?int $dept, ?int $pos): Collection
    {
        $emps = $this->employees($dept, $pos)->where('status', HrmEmployee::STATUS_ACTIVE)->limit(400)->get();
        $facts = collect();

        // Puantaj ağırdır: en çok 12 ay hesaplanır (aralığın son 12 ayı).
        $start = $from->copy()->startOfMonth();
        $end = $to->copy()->startOfMonth();
        if ($start->diffInMonths($end) > 11) {
            $start = $end->copy()->subMonths(11);
        }

        for ($m = $start->copy(); $m->lte($end); $m->addMonth()) {
            foreach (Timesheet::build($emps, $m->copy(), true) as $employeeId => $sheet) {
                $t = $sheet['totals'];
                $v = match ($measure) {
                    'worked_hours' => $t['worked'] / 60,
                    'late_minutes' => (float) $t['late_minutes'],
                    'overtime_hours' => $t['overtime'] / 60,
                    default => (float) $t['absent_days'],
                };
                $facts->push(['dims' => $this->dims($emps->firstWhere('id', $employeeId)) + ['month' => $m->format('Y-m')], 'v' => $v]);
            }
        }

        return $facts;
    }

    private function iseAlim(string $measure, Carbon $from, Carbon $to, ?int $dept, ?int $pos): Collection
    {
        $deptIds = $this->departmentIds($dept);
        $apps = HrmApplication::with(['posting.department:id,name', 'candidate:id,source'])->whereBetween('applied_at', [$from->toDateString(), $to->toDateString()])
            ->when($deptIds, fn ($q) => $q->whereHas('posting', fn ($p) => $p->whereIn('department_id', $deptIds)))
            ->when($pos, fn ($q) => $q->whereHas('posting', fn ($p) => $p->where('position_id', $pos)))->limit(20000)->get();

        if ($measure === 'hired') {
            $apps = $apps->where('outcome', 'hired');
        } elseif ($measure === 'avg_days') {
            $apps = $apps->filter(fn ($a) => $a->outcome === 'hired' && $a->closed_at !== null);
        }

        return $apps->map(fn ($a) => ['dims' => [
            'posting' => $a->posting?->title ?? 'Aday havuzu (ilansız)', 'department' => $a->posting?->department?->name ?? 'Departmansız',
            'source' => trim((string) $a->candidate?->source) !== '' ? $a->candidate->source : 'Belirtilmemiş',
            'outcome' => HrmApplication::OUTCOME_LABELS[$a->outcome] ?? $a->outcome, 'month' => $this->monthOf($a->applied_at),
        ], 'v' => $measure === 'avg_days' ? (float) $a->applied_at->diffInDays($a->closed_at) : 1])->values();
    }

    private function performans(string $measure, Carbon $from, Carbon $to, ?int $dept, ?int $pos): Collection
    {
        $emps = $this->employees($dept, $pos)->get()->keyBy('id');

        if ($measure === 'review_score') {
            return HrmReview::where('type', 'manager')->where('status', 'submitted')->whereNotNull('score')->whereIn('employee_id', $emps->keys())
                ->whereBetween('submitted_at', [$from, $to])->limit(20000)->get()
                ->map(fn ($r) => ['dims' => array_merge($this->dims($emps[$r->employee_id]), ['status' => 'Değerlendirildi', 'month' => $this->monthOf($r->submitted_at)]), 'v' => (float) $r->score])->values();
        }

        return HrmGoal::where('scope_type', 'employee')->whereIn('status', ['active', 'completed'])->whereIn('employee_id', $emps->keys())
            ->whereBetween('created_at', [$from, $to])->limit(20000)->get()
            ->map(fn ($g) => ['dims' => array_merge($this->dims($emps[$g->employee_id]), ['status' => HrmGoal::STATUS_LABELS[$g->status] ?? $g->status, 'month' => $this->monthOf($g->created_at)]),
                'v' => $measure === 'goals' ? 1 : (float) $g->progress()])->values();
    }

    private function egitim(string $measure, Carbon $from, Carbon $to, ?int $dept, ?int $pos): Collection
    {
        $emps = $this->employees($dept, $pos)->get()->keyBy('id');
        $parts = HrmTrainingParticipant::with('training.category:id,name')->whereIn('employee_id', $emps->keys())
            ->whereHas('training', fn ($t) => $t->where('status', '!=', 'cancelled')->whereBetween('start_date', [$from->toDateString(), $to->toDateString()]))->limit(20000)->get();

        if ($measure !== 'assigned') {
            $parts = $parts->where('completed', true);
        }

        return $parts->map(fn ($p) => ['dims' => $this->dims($emps[$p->employee_id]) + [
            'category' => $p->training->category?->name ?? 'Kategorisiz', 'training' => $p->training->title, 'month' => $this->monthOf($p->training->start_date),
        ], 'v' => $measure === 'hours' ? (float) $p->training->duration_hours : 1])->values();
    }

    // ── Yardımcılar ──

    /** Kapsama göre sınırlı personel sorgusu + departman (alt departmanlar dahil) ve pozisyon filtresi. */
    public function employees(?int $dept, ?int $pos): Builder
    {
        $q = $this->scope->query()->with(['department:id,name', 'position:id,name']);

        if ($ids = $this->departmentIds($dept)) {
            $q->whereIn('department_id', $ids);
        }
        if ($pos) {
            $q->where('position_id', $pos);
        }

        return $q->limit(5000);
    }

    private function departmentIds(?int $dept): ?array
    {
        if (! $dept) {
            return null;
        }
        $d = HrmDepartment::find($dept);

        return $d ? array_merge([$d->id], $d->descendantIds()) : [0];
    }

    private function dims(?HrmEmployee $e): array
    {
        if (! $e) {
            return [];
        }

        return [
            'department' => $e->department?->name ?? 'Departmansız', 'position' => $e->position?->name ?? 'Pozisyonsuz',
            'employment_type' => HrmEmployee::EMPLOYMENT_TYPES[$e->employment_type] ?? 'Belirtilmemiş',
            'status' => $e->status === HrmEmployee::STATUS_ACTIVE ? 'Aktif' : 'Ayrılmış', 'employee' => $e->fullName(),
        ];
    }

    private function monthOf($date): string
    {
        return $date ? Carbon::parse($date)->format('Y-m') : 'Belirtilmemiş';
    }

    private function num(float|int $v): float|int
    {
        $r = round((float) $v, 1);

        return floor($r) == $r ? (int) $r : $r;
    }
}
