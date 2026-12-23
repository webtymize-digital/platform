<?php

namespace Modules\Hrm\Support;

use Illuminate\Support\Collection;
use Modules\Hrm\Models\HrmSalary;

/** Personelin geçerli (bugün itibarıyla yürürlükteki, onaylı) ücret kaydı. */
final class SalaryLookup
{
    /**
     * @param  array<int,int>  $employeeIds
     * @return Collection<int,HrmSalary> personel id → güncel kayıt
     */
    public static function current(array $employeeIds): Collection
    {
        if (! $employeeIds) {
            return collect();
        }

        return HrmSalary::whereIn('employee_id', $employeeIds)
            ->where('status', HrmSalary::APPROVED)
            ->whereDate('effective_date', '<=', today()->toDateString())
            ->orderByDesc('effective_date')->orderByDesc('id')
            ->get()
            ->unique('employee_id')
            ->keyBy('employee_id');
    }

    public static function money(?float $n, string $currency = 'TRY'): string
    {
        if ($n === null) {
            return '—';
        }

        $symbol = ['TRY' => '₺', 'USD' => '$', 'EUR' => '€'][$currency] ?? $currency;

        return number_format($n, 2, ',', '.').' '.$symbol;
    }

    /** "45000" / "45000,50" biçimini destekler (form girişi). */
    public static function normalize(string $value): string
    {
        return number_format((float) str_replace(',', '.', $value), 2, '.', '');
    }
}
