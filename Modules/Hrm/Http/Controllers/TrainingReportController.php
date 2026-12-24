<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmTraining;
use Modules\Hrm\Models\HrmTrainingParticipant;
use Modules\Hrm\Models\HrmTrainingSurvey;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modül 9: eğitim raporları ve katılım takibi. Rota: /ik/egitim/rapor
 * Kapsamı tümü olmayan kullanıcı yalnızca kapsamındaki personelin rakamlarını görür. CSV: egitim.export.
 */
class TrainingReportController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    public function report(Request $request): View
    {
        $this->allow($request, 'egitim.view');
        [$year, $trainings, $byTraining, $byEmployee, $byCategory] = $this->data($request);

        return view('hrm::egitim.report', ['year' => $year, 'byTraining' => $byTraining, 'byEmployee' => $byEmployee, 'byCategory' => $byCategory, 'canExport' => $this->access->can('egitim.export'), 'surveyOn' => $this->settings->featureEnabled('egitim', 'anket') && $this->seesAll()]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->allow($request, 'egitim.export');
        [$year, $trainings, $byTraining, $byEmployee] = $this->data($request);
        $kind = $request->query('tur') === 'personel' ? 'personel' : 'egitim';
        $this->audit->tenant('hrm.employee_changed', "{$year} eğitim raporu dışa aktarıldı ({$kind}).", null, ['tur' => 'egitim_rapor']);
        $csv = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($kind, $byTraining, $byEmployee, $csv) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            if ($kind === 'egitim') {
                fputcsv($out, ['Eğitim', 'Kategori', 'Tarih', 'Süre (saat)', 'Durum', 'Atanan', 'Katılan', 'Tamamlayan', 'Tamamlama (%)'], ';');
                foreach ($byTraining as $r) {
                    fputcsv($out, [$csv($r['title']), $csv($r['category']), $r['date'], $r['hours'], $r['status'], $r['assigned'], $r['attended'], $r['completed'], $r['rate']], ';');
                }
            } else {
                fputcsv($out, ['Personel No', 'Ad Soyad', 'Departman', 'Atanan', 'Katıldığı', 'Tamamladığı', 'Tamamlanan saat'], ';');
                foreach ($byEmployee as $r) {
                    fputcsv($out, [$csv($r['number']), $csv($r['name']), $csv($r['department']), $r['assigned'], $r['attended'], $r['completed'], $r['hours']], ';');
                }
            }
            fclose($out);
        }, "egitim-raporu-{$kind}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0:int,1:mixed,2:array,3:array,4:array} */
    private function data(Request $request): array
    {
        $year = (int) $request->query('yil', today()->year);
        $year = $year >= 2000 && $year <= 2100 ? $year : today()->year;

        $query = HrmTraining::with('category')->whereBetween('start_date', ["{$year}-01-01", "{$year}-12-31"]);
        if (! $this->seesAll()) {
            $query->whereHas('participants', fn ($p) => $p->whereIn('employee_id', $this->scope->query()->select('id')));
        }
        $trainings = $query->orderBy('start_date')->get();

        $parts = HrmTrainingParticipant::with('employee.department')->whereIn('training_id', $trainings->pluck('id'))
            ->when(! $this->seesAll(), fn ($q) => $q->whereIn('employee_id', $this->scope->query()->select('id')))->get();
        $partsBy = $parts->groupBy('training_id');

        $surveyAvg = $this->settings->featureEnabled('egitim', 'anket') && $this->seesAll()
            ? HrmTrainingSurvey::whereIn('training_id', $trainings->pluck('id'))->get()->groupBy('training_id')->map(fn ($g) => round((float) $g->avg(fn ($s) => ($s->content_score + $s->trainer_score) / 2), 2))
            : collect();

        $byTraining = $trainings->map(function ($t) use ($partsBy, $surveyAvg) {
            $p = $partsBy->get($t->id, collect());
            $attended = $p->where('attendance', 'attended')->count();
            $done = $p->where('completed', true)->count();

            return ['id' => $t->id, 'title' => $t->title, 'category' => $t->category?->name ?? '', 'date' => $t->start_date->format('d.m.Y'), 'hours' => $t->hours(), 'status' => HrmTraining::STATUS_LABELS[$t->status],
                'assigned' => $p->count(), 'attended' => $attended, 'completed' => $done, 'rate' => $p->count() ? (int) round($done * 100 / $p->count()) : 0, 'survey' => $surveyAvg->get($t->id)];
        })->all();

        $byCategory = $trainings->groupBy(fn ($t) => $t->category?->name ?? 'Kategorisiz')->map(function ($g, $name) use ($partsBy) {
            $p = $g->flatMap(fn ($t) => $partsBy->get($t->id, collect()));

            return ['name' => $name, 'trainings' => $g->count(), 'assigned' => $p->count(), 'completed' => $p->where('completed', true)->count()];
        })->sortBy('name')->values()->all();

        $byEmployee = $parts->groupBy('employee_id')->map(function ($g) use ($trainings) {
            $e = $g->first()->employee;
            $done = $g->where('completed', true);

            return ['number' => $e->employee_number, 'name' => $e->fullName(), 'department' => $e->department?->name ?? '', 'assigned' => $g->count(), 'attended' => $g->where('attendance', 'attended')->count(),
                'completed' => $done->count(), 'hours' => (float) $done->sum(fn ($p) => (float) ($trainings->firstWhere('id', $p->training_id)?->duration_hours ?? 0)), 'id' => $e->id];
        })->sortBy('name')->values()->all();

        return [$year, $trainings, $byTraining, $byEmployee, $byCategory];
    }

    private function seesAll(): bool
    {
        return $this->access->isAdmin() || $this->access->scope() === 'all';
    }
}
