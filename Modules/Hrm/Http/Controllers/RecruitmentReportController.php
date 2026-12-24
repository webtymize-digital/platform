<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmApplication;
use Modules\Hrm\Models\HrmInterview;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Modül 5.5: işe alım raporları (özellik: raporlar). Adaylara ait kişisel veri içermez, yalnızca sayılar ve oranlar. */
class RecruitmentReportController
{
    use AuthorizesHrm;

    public function __construct(private HrmSettings $settings, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        return view('hrm::ise_alim.reports', $this->data($request));
    }

    public function export(Request $request): StreamedResponse
    {
        $d = $this->data($request, 'ise_alim.export');
        $this->audit->tenant('hrm.employee_changed', 'İşe alım raporu dışa aktarıldı.', null, ['tur' => 'ise_alim_rapor']);
        $csv = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($d, $csv) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['İlan', 'Başvuru', 'Süren', 'İşe alınan', 'Olumsuz', 'Vazgeçen'], ';');
            foreach ($d['byPosting'] as $r) {
                fputcsv($out, [$csv($r['title']), $r['total'], $r['open'], $r['hired'], $r['rejected'], $r['withdrawn']], ';');
            }
            fputcsv($out, [], ';');
            fputcsv($out, ['Kaynak', 'Başvuru', 'İşe alınan'], ';');
            foreach ($d['bySource'] as $r) {
                fputcsv($out, [$csv($r['source']), $r['total'], $r['hired']], ';');
            }
            fclose($out);
        }, 'ise-alim-raporu.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function data(Request $request, string $permission = 'ise_alim.view'): array
    {
        abort_unless($this->settings->featureEnabled('ise_alim', 'raporlar'), 404);
        $this->allow($request, $permission);

        $from = $this->date((string) $request->query('baslangic', ''), Carbon::today()->subMonths(6));
        $to = $this->date((string) $request->query('bitis', ''), Carbon::today());

        $apps = HrmApplication::with(['candidate:id,source', 'posting:id,title'])->whereBetween('applied_at', [$from->toDateString(), $to->toDateString()])->limit(20000)->get();

        $byPosting = $apps->groupBy(fn ($a) => $a->posting?->title ?? 'Aday havuzu (ilansız)')->map(fn ($g, $title) => [
            'title' => $title, 'total' => $g->count(), 'open' => $g->where('outcome', 'open')->count(), 'hired' => $g->where('outcome', 'hired')->count(),
            'rejected' => $g->where('outcome', 'rejected')->count(), 'withdrawn' => $g->where('outcome', 'withdrawn')->count(),
        ])->sortByDesc('total')->values();

        $bySource = $apps->groupBy(fn ($a) => trim((string) $a->candidate?->source) !== '' ? $a->candidate->source : 'Belirtilmemiş')->map(fn ($g, $s) => [
            'source' => $s, 'total' => $g->count(), 'hired' => $g->where('outcome', 'hired')->count(),
        ])->sortByDesc('total')->values();

        $hired = $apps->where('outcome', 'hired')->filter(fn ($a) => $a->closed_at !== null);
        $closedCount = $apps->whereIn('outcome', ['hired', 'rejected'])->count();
        $interviews = HrmInterview::whereIn('application_id', $apps->pluck('id'))->whereIn('result', ['positive', 'negative'])->pluck('result');

        return [
            'from' => $from, 'to' => $to,
            'total' => $apps->count(), 'open' => $apps->where('outcome', 'open')->count(), 'hiredCount' => $apps->where('outcome', 'hired')->count(),
            'rejectedCount' => $apps->where('outcome', 'rejected')->count(),
            'avgDays' => $hired->isEmpty() ? null : (int) round($hired->avg(fn ($a) => $a->applied_at->diffInDays($a->closed_at))),
            'positiveRate' => $closedCount > 0 ? (int) round($apps->where('outcome', 'hired')->count() / $closedCount * 100) : null,
            'interviewPositive' => $interviews->where(fn ($r) => $r === 'positive')->count(), 'interviewNegative' => $interviews->where(fn ($r) => $r === 'negative')->count(),
            'byPosting' => $byPosting, 'bySource' => $bySource,
            'byStage' => collect(HrmApplication::STAGES)->map(fn ($label, $key) => ['label' => $label, 'count' => $apps->where('outcome', 'open')->where('stage', $key)->count()]),
            'canExport' => app(\Modules\Hrm\Support\HrmAccess::class)->can('ise_alim.export'),
        ];
    }

    private function date(string $value, Carbon $fallback): Carbon
    {
        try {
            return $value !== '' ? Carbon::parse($value)->startOfDay() : $fallback->copy();
        } catch (\Throwable) {
            return $fallback->copy();
        }
    }
}
