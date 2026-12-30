<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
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
 * Sonuçlar yalnızca yönetici hesaplarına (yönetici ya da kapsamı kendisinden geniş olan hesap) açıktır, kendi kapsamındaki personel için.
 * Kullanıcı (yalnız kendisi kapsamlı) hesaplar rapor ve sonuçları görmez (404); yalnızca kendi öz değerlendirmesini doldurur.
 * Değerlendiren adları ve yorumlar yalnızca yönetime (tüm kapsam + güncelleme yetkisi) gösterilir.
 */
class PerformanceReportController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    public function report(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $this->requireLead();

        // Henüz dönem yoksa 404 değil, boş durum gösterilir (sekme her zaman açılabilmeli)
        if (! (int) $request->query('donem', 0) && ! HrmReviewCycle::query()->exists()) {
            return view('hrm::performans.report', [
                'cycle' => null, 'cycles' => collect(), 'employees' => collect(), 'results' => [], 'byDepartment' => collect(), 'canExport' => false, 'manage' => $this->manage(),
            ]);
        }

        [$cycle, $employees, $results] = $this->reportData($request);

        $byDepartment = $employees->groupBy(fn ($e) => $e->department?->name ?? 'Departmansız')->map(function ($g, $name) use ($results) {
            $scores = $g->map(fn ($e) => $results[$e->id]['overall'] ?? null)->filter(fn ($s) => $s !== null);

            return ['name' => $name, 'people' => $g->count(), 'scored' => $scores->count(), 'avg' => $scores->isEmpty() ? null : round((float) $scores->avg(), 2)];
        })->sortBy('name')->values();

        return view('hrm::performans.report', [
            'cycle' => $cycle, 'cycles' => HrmReviewCycle::orderByDesc('id')->limit(50)->get(['id', 'name', 'status']),
            'employees' => $employees, 'results' => $results, 'byDepartment' => $byDepartment,
            'canExport' => $this->access->can('performans.export'), 'manage' => $this->manage(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->allow($request, 'performans.export');
        $this->requireLead();
        [$cycle, $employees, $results] = $this->reportData($request);
        $this->audit->tenant('hrm.employee_changed', "“{$cycle->name}” performans raporu dışa aktarıldı.", $cycle, ['tur' => 'performans_rapor']);
        $csv = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($employees, $results, $csv) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Personel No', 'Ad Soyad', 'Departman', 'Öz', 'Yönetici', 'Genel puan'], ';');
            foreach ($employees as $e) {
                $r = $results[$e->id];
                fputcsv($out, [$csv($e->employee_number), $csv($e->fullName()), $csv($e->department?->name), $r['types']['self']['mean'], $r['types']['manager']['mean'], $r['overall']], ';');
            }
            fclose($out);
        }, 'performans-raporu.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Bir personelin bir dönemdeki sonucu. */
    public function result(Request $request, int $cycleId, int $employeeId): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $this->requireLead();
        $cycle = HrmReviewCycle::with('form.allItems')->findOrFail($cycleId);
        $employee = $this->scope->query()->with('department')->findOrFail($employeeId);

        $manage = $this->manage();
        $results = ReviewResults::build($cycle->id, [$employee->id])[$employee->id];
        $reviews = HrmReview::with('reviewer')->where('cycle_id', $cycle->id)->where('employee_id', $employee->id)->where('status', 'submitted')->whereIn('type', array_keys(HrmReview::TYPES))->get();

        $answers = HrmReviewAnswer::whereIn('review_id', $reviews->pluck('id'))->get()->groupBy('item_id');
        $byReview = $reviews->keyBy('id');
        $items = ($cycle->form?->allItems ?? collect())->filter(fn ($i) => $i->archived_at === null || $answers->has($i->id));
        $itemMeans = [];
        foreach ($items as $item) {
            $g = $answers->get($item->id) ?? collect();
            foreach (array_keys(HrmReview::TYPES) as $type) {
                $scores = $g->filter(fn ($a) => ($byReview[$a->review_id]->type ?? null) === $type)->pluck('score');
                $itemMeans[$item->id][$type] = $scores->isEmpty() ? null : round((float) $scores->avg(), 2);
            }
        }

        return view('hrm::performans.result', [
            'cycle' => $cycle, 'employee' => $employee, 'results' => $results, 'itemMeans' => $itemMeans, 'items' => $items->values(), 'manage' => $manage,
            'comments' => $reviews->filter(fn ($r) => $r->comment)->values(),
        ]);
    }

    // ── Yardımcılar ──

    /** @return array{0: HrmReviewCycle, 1: \Illuminate\Support\Collection, 2: array} */
    private function reportData(Request $request): array
    {
        $this->gate();
        $this->allow($request, 'performans.view');

        $cycle = ($id = (int) $request->query('donem', 0)) > 0 ? HrmReviewCycle::findOrFail($id) : (HrmReviewCycle::orderByDesc('id')->first() ?? abort(404, 'Henüz değerlendirme dönemi yok.'));
        $employees = $this->scope->query()->with('department')->where('status', 'active')
            ->when($cycle->department_id, fn ($q) => $q->where('department_id', $cycle->department_id))
            ->orderBy('first_name')->orderBy('last_name')->limit(1000)->get();

        return [$cycle, $employees, ReviewResults::build($cycle->id, $employees->pluck('id'))];
    }

    /** Kullanıcı (yalnız kendisi kapsamlı) hesaplar sonuçları ve raporları göremez; varlığı da sızdırılmaz. */
    private function requireLead(): void
    {
        abort_unless($this->access->isAdmin() || $this->access->scope() !== 'self', 404);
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
