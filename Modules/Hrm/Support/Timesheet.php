<?php

namespace Modules\Hrm\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmHoliday;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmOvertimeRequest;
use Modules\Hrm\Models\HrmScheduleAssignment;
use Modules\Hrm\Models\HrmTimeEntry;
use Modules\Hrm\Models\HrmWorkSchedule;

/**
 * Aylık puantaj hesabı. Kurallar:
 *  - Çalışma düzeni: personele atanan (tarihe göre en yeni) > departmana (ve üst departmanlara) atanan > firmanın varsayılan düzeni.
 *  - Yalnızca ONAYLI kayıtlar sayılır. Çıkışı girilmemiş kayıt süreye katılmaz, "açık kayıt" diye işaretlenir.
 *  - Ücretsiz mola, 4 saatten uzun çalışılan günlerde düşülür.
 *  - Geç kalma / erken çıkma: tolerans aşılırsa planlanan saate göre fark dakikası sayılır.
 *  - Fazla mesai: yalnızca ONAYLI fazla mesai talebi kadar (gerçekten fazla çalışılan süreyi aşamaz).
 *  - Devamsızlık: çalışma günü, tatil/izin değil, bugünden önce ve hiç kayıt yok.
 *  - Onaylı tam gün izin günü beklenen süreden düşer; tek günlük kısmi izin, izin süresi kadar azaltır.
 */
final class Timesheet
{
    public const UNPAID_BREAK_THRESHOLD = 240;

    /**
     * @param  Collection<int,HrmEmployee>  $employees
     * @return array<int,array{days: array<string,array>, totals: array<string,int>}>  [personel id]
     */
    public static function build(Collection $employees, Carbon $month, bool $withLeaves = true): array
    {
        $start = $month->copy()->startOfMonth()->startOfDay();
        $end = $month->copy()->endOfMonth()->startOfDay();
        $today = Carbon::today();
        $ids = $employees->pluck('id')->all();

        $schedules = HrmWorkSchedule::get()->keyBy('id');
        $default = $schedules->first(fn (HrmWorkSchedule $s) => $s->is_default && $s->is_active);
        $assignments = HrmScheduleAssignment::orderBy('valid_from')->orderBy('id')->get()->groupBy(fn ($a) => $a->target_type.':'.$a->target_id);
        $parents = HrmDepartment::get(['id', 'parent_id'])->pluck('parent_id', 'id')->all();
        $holidays = HrmHoliday::whereBetween('date', [$start->toDateString(), $end->toDateString()])->get()->map(fn ($h) => $h->date->toDateString())->flip();

        $entries = HrmTimeEntry::whereIn('employee_id', $ids)->where('status', HrmTimeEntry::APPROVED)
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])->orderBy('clock_in')->get()
            ->groupBy(fn ($e) => $e->employee_id.'|'.$e->work_date->toDateString());

        $overtime = HrmOvertimeRequest::whereIn('employee_id', $ids)->where('status', 'approved')
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])->get()
            ->groupBy(fn ($o) => $o->employee_id.'|'.$o->work_date->toDateString())->map(fn ($g) => (int) $g->sum('minutes'));

        $leaves = $withLeaves
            ? HrmLeaveRequest::whereIn('employee_id', $ids)->where('status', HrmLeaveRequest::APPROVED)
                ->where('start_date', '<=', $end->toDateString())->where('end_date', '>=', $start->toDateString())->get()->groupBy('employee_id')
            : collect();

        $out = [];

        foreach ($employees as $e) {
            $days = [];
            $t = ['workdays' => 0, 'expected' => 0, 'worked' => 0, 'late_days' => 0, 'late_minutes' => 0, 'early_days' => 0, 'early_minutes' => 0,
                'overtime' => 0, 'missing' => 0, 'absent_days' => 0, 'leave_days' => 0, 'open_entries' => 0];

            for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                $date = $d->toDateString();
                $schedule = self::scheduleFor($e, $d, $assignments, $parents, $schedules, $default);
                $holiday = $holidays->has($date);
                $employed = ($e->hire_date === null || $d->gte($e->hire_date->copy()->startOfDay())) && ($e->left_at === null || $d->lte($e->left_at->copy()->startOfDay()));
                $workday = $employed && $schedule && $schedule->worksOn($d->dayOfWeekIso) && ! $holiday;

                $fraction = 0.0;   // izinli oran
                foreach ($leaves->get($e->id, []) as $l) {
                    if ($d->gte($l->start_date->copy()->startOfDay()) && $d->lte($l->end_date->copy()->startOfDay())) {
                        $single = $l->start_date->equalTo($l->end_date);
                        $fraction = max($fraction, $single ? min(1.0, (float) $l->days) : 1.0);
                    }
                }

                $dayEntries = $entries->get($e->id.'|'.$date, collect());
                $closed = $dayEntries->filter(fn ($x) => $x->clock_out !== null);
                $open = $dayEntries->count() - $closed->count();
                $worked = (int) $closed->sum(fn ($x) => $x->clock_in->diffInMinutes($x->clock_out));
                if ($schedule && ! $schedule->break_paid && $schedule->break_minutes > 0 && $worked > self::UNPAID_BREAK_THRESHOLD) {
                    $worked = max(0, $worked - (int) $schedule->break_minutes);
                }

                $expected = $workday ? (int) round($schedule->expectedMinutes() * (1 - $fraction)) : 0;
                $late = $early = $over = $missing = 0;
                $absent = false;

                if ($workday && $fraction < 1.0 && $closed->isNotEmpty()) {
                    $first = $closed->first()->clock_in;
                    $last = $closed->sortByDesc('clock_out')->first()->clock_out;
                    [$sh, $sm] = array_map('intval', explode(':', $schedule->start_time));
                    [$eh, $em] = array_map('intval', explode(':', $schedule->end_time));
                    $sched = $d->copy()->setTime($sh, $sm);
                    $schedEnd = $d->copy()->setTime($eh, $em);
                    if ($schedule->isOvernight()) {
                        $schedEnd->addDay();
                    }
                    $grace = (int) $schedule->grace_minutes;
                    if ($fraction == 0.0) {   // kısmi izinli günde saat karşılaştırması yapılmaz
                        $diff = (int) $sched->diffInMinutes($first, false);
                        $late = $diff > $grace ? $diff : 0;
                        $diffEnd = (int) $last->diffInMinutes($schedEnd, false);
                        $early = $diffEnd > $grace ? $diffEnd : 0;
                    }
                    $extra = max(0, $worked - $expected);
                    $over = min($extra, (int) ($overtime[$e->id.'|'.$date] ?? 0));
                    $missing = max(0, $expected - $worked);
                } elseif ($workday && $fraction < 1.0 && $dayEntries->isEmpty() && $d->lt($today)) {
                    $absent = true;
                }

                if ($workday) {
                    $t['workdays']++;
                    $t['expected'] += $expected;
                    if ($fraction >= 1.0) {
                        $t['leave_days']++;
                    }
                }
                $t['worked'] += $worked;
                $t['late_minutes'] += $late;
                $t['late_days'] += $late > 0 ? 1 : 0;
                $t['early_minutes'] += $early;
                $t['early_days'] += $early > 0 ? 1 : 0;
                $t['overtime'] += $over;
                $t['missing'] += $missing;
                $t['absent_days'] += $absent ? 1 : 0;
                $t['open_entries'] += $open;

                $days[$date] = [
                    'date' => $d->copy(), 'schedule' => $schedule?->name, 'workday' => $workday, 'holiday' => $holiday, 'leave' => $fraction,
                    'first_in' => $closed->first()?->clock_in, 'last_out' => $closed->isNotEmpty() ? $closed->sortByDesc('clock_out')->first()->clock_out : null,
                    'worked' => $worked, 'expected' => $expected, 'late' => $late, 'early' => $early, 'overtime' => $over, 'missing' => $missing,
                    'absent' => $absent, 'open' => $open,
                ];
            }

            $out[$e->id] = ['days' => $days, 'totals' => $t];
        }

        return $out;
    }

    /** Personelin o gün için geçerli çalışma düzeni (yoksa null). */
    public static function scheduleFor(HrmEmployee $e, Carbon $date, Collection $assignments, array $parents, Collection $schedules, ?HrmWorkSchedule $default): ?HrmWorkSchedule
    {
        $pick = function (string $type, ?int $id) use ($assignments, $date, $schedules) {
            if ($id === null) {
                return null;
            }
            $match = $assignments->get($type.':'.$id, collect())->filter(fn ($a) => $a->valid_from->lte($date))->last();

            return $match ? $schedules->get($match->schedule_id) : null;
        };

        if ($s = $pick('employee', $e->id)) {
            return $s;
        }

        $dept = $e->department_id;
        $guard = 0;
        while ($dept !== null && $guard++ < 20) {
            if ($s = $pick('department', $dept)) {
                return $s;
            }
            $dept = $parents[$dept] ?? null;
        }

        return $default;
    }

    /** 125 → "2 sa 5 dk" */
    public static function fmt(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $h > 0 ? ($m > 0 ? "{$h} sa {$m} dk" : "{$h} sa") : "{$m} dk";
    }
}
