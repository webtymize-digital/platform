<?php

namespace Modules\Hrm\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmHoliday;
use Modules\Hrm\Models\HrmLeaveBalance;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;

/**
 * İzin hesapları: çalışma günü sayımı ve bakiye (hak, kullanılan, bekleyen, kalan).
 * Kullanılan ve bekleyen günler talep kayıtlarından hesaplanır; ayrı sayaç tutulmaz, bu yüzden tutarsızlık olmaz.
 */
final class LeaveCalculator
{
    public const DEFAULT_TIERS = [['years' => 1, 'days' => 14], ['years' => 5, 'days' => 20], ['years' => 15, 'days' => 26]];

    /** @return array<int,string> aralıktaki resmi tatil tarihleri (Y-m-d) */
    public static function holidayDates(Carbon $start, Carbon $end): array
    {
        return HrmHoliday::whereBetween('date', [$start->toDateString(), $end->toDateString()])->get()
            ->map(fn (HrmHoliday $h) => $h->date->toDateString())->all();
    }

    /** Hafta sonları (Cmt-Paz) ve resmi tatiller çıkarılarak çalışma günü sayısı. */
    public static function workingDays(Carbon $start, Carbon $end): int
    {
        $holidays = self::holidayDates($start, $end);
        $count = 0;

        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if ($d->dayOfWeekIso >= 6 || in_array($d->toDateString(), $holidays, true)) {
                continue;
            }
            $count++;
        }

        return $count;
    }

    /** Türün kuralından yıllık hak; null = sınırsız. */
    public static function defaultEntitlement(HrmEmployee $employee, HrmLeaveType $type, int $year): ?float
    {
        if ($type->accrual === 'fixed') {
            return $type->annual_days;
        }

        if ($type->accrual !== 'seniority') {
            return null;
        }

        if (! $employee->hire_date) {
            return 0.0;
        }

        $service = $year - $employee->hire_date->year;   // yıl sonunda tamamlanan hizmet yılı
        $tiers = collect($type->seniority_tiers ?: self::DEFAULT_TIERS)->sortByDesc('years');

        foreach ($tiers as $tier) {
            if ($service >= (int) $tier['years']) {
                return (float) $tier['days'];
            }
        }

        return 0.0;
    }

    /**
     * @param  Collection<int,HrmEmployee>  $employees
     * @param  Collection<int,HrmLeaveType>  $types
     * @return array<int,array<int,array{entitled:?float,used:float,pending:float,remaining:?float,manual:bool}>>  [personel][tür]
     */
    public static function summary(Collection $employees, Collection $types, int $year): array
    {
        $ids = $employees->pluck('id')->all();
        $overrides = HrmLeaveBalance::whereIn('employee_id', $ids)->where('year', $year)->get()
            ->keyBy(fn (HrmLeaveBalance $b) => $b->employee_id.'-'.$b->leave_type_id);

        $sums = HrmLeaveRequest::whereIn('employee_id', $ids)
            ->whereIn('status', [HrmLeaveRequest::PENDING, HrmLeaveRequest::APPROVED])
            ->whereBetween('start_date', ["{$year}-01-01", "{$year}-12-31"])
            ->selectRaw('employee_id, leave_type_id, status, SUM(days) as total')
            ->groupBy('employee_id', 'leave_type_id', 'status')->get();

        $totals = [];
        foreach ($sums as $row) {
            $totals[$row->employee_id.'-'.$row->leave_type_id][$row->status] = (float) $row->total;
        }

        $out = [];
        foreach ($employees as $e) {
            foreach ($types as $t) {
                $key = $e->id.'-'.$t->id;
                $manual = $overrides->has($key);
                $entitled = $manual ? (float) $overrides[$key]->entitled : self::defaultEntitlement($e, $t, $year);
                $used = $totals[$key][HrmLeaveRequest::APPROVED] ?? 0.0;
                $pending = $totals[$key][HrmLeaveRequest::PENDING] ?? 0.0;

                $out[$e->id][$t->id] = [
                    'entitled' => $entitled, 'used' => $used, 'pending' => $pending, 'manual' => $manual,
                    'remaining' => $entitled === null ? null : $entitled - $used,
                ];
            }
        }

        return $out;
    }

    /** Bir iş günü 8 saat sayılır; saat aralığı gün karşılığına çevrilir (en çok 1 gün, 2 ondalık). */
    public static function daysFromHours(string $start, string $end): float
    {
        [$sh, $sm] = array_map('intval', explode(':', $start));
        [$eh, $em] = array_map('intval', explode(':', $end));
        $hours = max(0, (($eh * 60 + $em) - ($sh * 60 + $sm)) / 60);

        return round(min(1.0, $hours / 8), 2);
    }

    /** 1.0 → "1", 2.5 → "2,5", 0.63 → "0,63" */
    public static function fmt(?float $n): string
    {
        if ($n === null) {
            return '—';
        }

        return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    }
}
