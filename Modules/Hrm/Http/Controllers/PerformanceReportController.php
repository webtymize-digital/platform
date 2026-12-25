<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmGoal;
use Modules\Hrm\Models\HrmReview;
use Modules\Hrm\Models\HrmReviewAnswer;
use Modules\Hrm\Models\HrmReviewCycle;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Support\ReviewResults;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modül 8: değerlendirme sonuçları ve performans raporları. Rota: /ik/performans/rapor, /ik/performans/sonuc
 *
 * Sonuçların kimlere açık olduğu "sonuç görünürlüğü" ayarıyla belirlenir:
 *   hr       : yalnızca yönetim (tüm kapsam + güncelleme yetkisi)
 *   manager  : yönetim ve kapsamındaki yöneticiler (varsayılan)
 *   employee : yukarıdakiler + çalışan kendi sonucunu, dönem kapandıktan sonra
 * Gizlilik: ekip arkadaşı / ast sonuçları en az 2 yanıt olunca ortalama olarak görünür; değerlendiren adları ve yorumlar yalnızca yönetime açıktır.
 */
class PerformanceReportController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    public function report(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');

        // Henüz dönem yoksa 404 değil, boş durum gösterilir (sekme her zaman açılabilmeli)
        if (! (int) $request->query('donem', 0) && ! HrmReviewCycle::query()->exists()) {
            return view('hrm::performans.report', [
                'cycle' => null, 'cycles' => collect(), 'employees' => collect(), 'results' => [], 'goalRates' => [], 'byDepartment' => collect(),
                'canExport' => false, 'manage' => $this->manage(),
                'visibility' => $this->settings->row()->review_results_visibility ?? 'manager',
            ]);
        }

        [$cycle, $employees, $results, $goalRates] = $this->reportData($request);

        $byDepartment = $employees->groupBy(fn ($e) => $e->department?->name ?? 'Departmansız')->map(function ($g, $name) use ($results, $goalRates) {
            $scores = $g->map(fn ($e) => $results[$e->id]['overall'] ?? null)->filter(fn ($s) => $s !== null);
            $rates = $g->map(fn ($e) => $goalRates[$e->id] ?? null)->filter(fn ($r) => $r !== null);

            return ['name' => $name, 'people' => $g->count(), 'scored' => $scores->count(), 'avg' => $scores->isEmpty() ? null : round((float) $scores->avg(), 2),
                'goal' => $rates->isEmpty() ? null : (int) round($rates->avg())];
        })->sortBy('name')->values();

        return view('hrm::performans.report', [
            'cycle' => $cycle, 'cycles' => HrmReviewCycle::orderByDesc('id')->limit(50)->get(['id', 'name', 'status']),
            'employees' => $employees, 'results' => $results, 'goalRates' => $goalRates, 'byDepartment' => $byDepartment,
            'canExport' => $this->access->can('performans.export'), 'manage' => $this->manage(),
            'visibility' => $this->settings->row()->review_results_visibility ?? 'manager',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->allow($request, 'performans.export');
        [$cycle, $employees, $results, $goalRates] = $this->reportData($request);
        $this->audit->tenant('hrm.employee_changed', "“{$cycle->name}” performans raporu dışa aktarıldı.", $cycle, ['tur' => 'performans_rapor']);
        $csv = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($employees, $results, $goalRates, $csv) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Personel No', 'Ad Soyad', 'Departman', 'Öz', 'Yönetici', 'Ekip arkadaşı', 'Ast', 'Genel puan', 'Hedef gerçekleşme (%)'], ';');
            foreach ($employees as $e) {
                $r = $results[$e->id];
                fputcsv($out, [$csv($e->employee_number), $csv($e->fullName()), $csv($e->department?->name), $r['types']['self']['mean'], $r['types']['manager']['mean'],
                    $r['types']['peer']['count'] >= ReviewResults::MIN_ANONYMOUS || $this->manage() ? $r['types']['peer']['mean'] : '',
                    $r['types']['subordinate']['count'] >= ReviewResults::MIN_ANONYMOUS || $this->manage() ? $r['types']['subordinate']['mean'] : '', $r['overall'], $goalRates[$e->id] ?? ''], ';');
            }
            fclose($out);
        }, 'performans-raporu.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Bir personelin bir dönemdeki sonucu. */
    public function result(Request $request, int $cycleId, int $employeeId): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $cycle = HrmReviewCycle::with('form.items')->findOrFail($cycleId);
        $employee = $this->scope->query()->with('department')->findOrFail($employeeId);
        $this->authorizeResults($cycle, $employee->id);

        $manage = $this->manage();
        $results = ReviewResults::build($cycle->id, [$employee->id])[$employee->id];
        $reviews = HrmReview::with('reviewer')->where('cycle_id', $cycle->id)->where('employee_id', $employee->id)->where('status', 'submitted')->get();

        $itemMeans = [];
        $answers = HrmReviewAnswer::whereIn('review_id', $reviews->pluck('id'))->get()->groupBy('item_id');
        foreach ($cycle->form?->items ?? [] as $item) {
            $g = $answers->get($item->id) ?? collect();
            $byReview = $reviews->keyBy('id');
            $perType = [];
            foreach (array_keys(HrmReview::TYPES) as $type) {
                $scores = $g->filter(fn ($a) => ($byReview[$a->review_id]->type ?? null) === $type)->pluck('score');
                $perType[$type] = ($type === 'peer' || $type === 'subordinate') && ! $manage && $scores->count() < ReviewResults::MIN_ANONYMOUS ? null : ($scores->isEmpty() ? null : round((float) $scores->avg(), 2));
            }
            $itemMeans[$item->id] = $perType;
        }

        return view('hrm::performans.result', [
            'cycle' => $cycle, 'employee' => $employee, 'results' => $results, 'itemMeans' => $itemMeans, 'manage' => $manage,
            'minAnonymous' => ReviewResults::MIN_ANONYMOUS,
            'comments' => $reviews->filter(fn ($r) => $r->comment && ($manage || in_array($r->type, ['self', 'manager'], true)))->values(),
            'goals' => HrmGoal::where('employee_id', $employee->id)->where('cycle_id', $cycle->id)->whereIn('status', ['active', 'completed'])->get(),
        ]);
    }

    public function setVisibility(Request $request): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'ayarlar.manage');
        $value = $request->validate(['visibility' => ['required', Rule::in(['hr', 'manager', 'employee'])]], ['visibility.required' => 'Bir seçenek seçin.'])['visibility'];
        $this->settings->row()->update(['review_results_visibility' => $value]);
        $this->audit->tenant('hrm.employee_changed', 'Performans sonuç görünürlüğü ayarı değiştirildi.', null, ['tur' => 'performans_ayar', 'deger' => $value]);

        return back()->with('status', 'Sonuç görünürlüğü güncellendi.');
    }

    // ── Yardımcılar ──

    /** @return array{0: HrmReviewCycle, 1: \Illuminate\Support\Collection, 2: array, 3: array<int,int>} */
    private function reportData(Request $request): array
    {
        $this->gate();
        $this->allow($request, 'performans.view');

        $cycle = ($id = (int) $request->query('donem', 0)) > 0 ? HrmReviewCycle::findOrFail($id) : (HrmReviewCycle::orderByDesc('id')->first() ?? abort(404, 'Henüz değerlendirme dönemi yok.'));
        $this->authorizeResults($cycle, null);

        $query = $this->scope->query()->with('department')->where('status', 'active')->orderBy('first_name')->orderBy('last_name');
        if (! $this->manage() && $this->access->scope() === 'self') {
            $query->whereKey($this->scope->own()?->id ?? 0);
        }
        $employees = $query->limit(1000)->get();

        $goalRates = HrmGoal::whereIn('employee_id', $employees->pluck('id'))->where('cycle_id', $cycle->id)->whereIn('status', ['active', 'completed'])->get()
            ->groupBy('employee_id')->map(fn ($g) => (int) round($g->avg(fn ($x) => $x->progress())))->all();

        return [$cycle, $employees, ReviewResults::build($cycle->id, $employees->pluck('id')), $goalRates];
    }

    /** Görünürlük ayarına göre sonuçlara erişim; olmazsa 404 (varlığı sızdırılmaz). */
    private function authorizeResults(HrmReviewCycle $cycle, ?int $employeeId): void
    {
        if ($this->manage()) {
            return;
        }

        $visibility = $this->settings->row()->review_results_visibility ?? 'manager';
        $ownId = $this->scope->own()?->id;
        $isSelfOnly = $this->access->scope() === 'self';
        $subjectOnly = $employeeId === null ? $isSelfOnly : ($employeeId === $ownId && $isSelfOnly);

        if ($isSelfOnly) {
            // yalnızca kendi sonucu: ayar "çalışan" olmalı ve dönem kapanmış olmalı
            abort_unless($visibility === 'employee' && $cycle->status === 'closed' && ($employeeId === null || $subjectOnly), 404);

            return;
        }

        abort_if($visibility === 'hr', 404);
    }

    private function manage(): bool
    {
        return $this->access->can('performans.update') && ($this->access->isAdmin() || $this->access->scope() === 'all');
    }

    private function gate(): void
    {
        abort_unless($this->settings->featureEnabled('performans', 'degerlendirme'), 404);
    }
}
