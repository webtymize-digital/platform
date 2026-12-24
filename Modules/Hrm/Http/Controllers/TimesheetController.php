<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Support\Timesheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Aylık puantaj (özellik: puantaj). Kapsamdaki personel için; dışa aktarma devam.export ister ve kayıt bırakır. */
class TimesheetController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        abort_unless($this->settings->featureEnabled('devam', 'puantaj'), 404);
        [$month, $employees, $sheets] = $this->data($request);

        $detail = null;
        $detailId = (int) $request->query('personel', 0);
        if ($detailId > 0) {
            $detail = $employees->firstWhere('id', $detailId);
        }

        return view('hrm::devam.timesheet', [
            'month' => $month, 'employees' => $employees, 'sheets' => $sheets, 'detail' => $detail,
            'canExport' => $this->access->can('devam.export'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless($this->settings->featureEnabled('devam', 'puantaj'), 404);
        $this->allow($request, 'devam.export');
        [$month, $employees, $sheets] = $this->data($request);

        $this->audit->tenant('hrm.leave_changed', 'Puantaj dışa aktarıldı ('.$month->format('m.Y').', '.$employees->count().' personel).', null, ['tur' => 'puantaj_disa_aktarim', 'ay' => $month->format('Y-m')]);

        $csv = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($employees, $sheets, $csv) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Personel No', 'Ad Soyad', 'Çalışma günü', 'Beklenen (dk)', 'Çalışılan (dk)', 'Geç kalma (gün)', 'Geç kalma (dk)', 'Erken çıkma (gün)', 'Erken çıkma (dk)', 'Fazla mesai (dk)', 'Eksik süre (dk)', 'Devamsızlık (gün)', 'İzinli (gün)', 'Açık kayıt'], ';');
            foreach ($employees as $e) {
                $t = $sheets[$e->id]['totals'];
                fputcsv($out, [$csv($e->employee_number), $csv($e->fullName()), $t['workdays'], $t['expected'], $t['worked'], $t['late_days'], $t['late_minutes'], $t['early_days'], $t['early_minutes'], $t['overtime'], $t['missing'], $t['absent_days'], $t['leave_days'], $t['open_entries']], ';');
            }
            fclose($out);
        }, 'puantaj-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: Carbon, 1: \Illuminate\Support\Collection, 2: array} */
    private function data(Request $request): array
    {
        $this->allow($request, 'devam.view');

        try {
            $month = Carbon::createFromFormat('Y-m-d', ((string) $request->query('ay', now()->format('Y-m'))).'-01')->startOfMonth();
        } catch (\Throwable) {
            $month = now()->startOfMonth();
        }

        $employees = $this->scope->query()->whereNull('archived_at')
            ->where(function ($q) use ($month) {   // o ay içinde çalışmış olanlar
                $q->where('status', 'active')->orWhereNull('left_at')->orWhere('left_at', '>=', $month->toDateString());
            })->orderBy('first_name')->orderBy('last_name')->limit(1000)->get();

        return [$month, $employees, Timesheet::build($employees, $month, $this->settings->moduleEnabled('izin'))];
    }
}
