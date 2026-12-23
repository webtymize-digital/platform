<?php

namespace Modules\Hrm\Support;

use Illuminate\Support\Facades\DB;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmSetting;

/** Otomatik personel numarası: firma başına sayaç (P00001, P00002…). Elle girilmiş numaralarla çakışmaz. */
class EmployeeNumbers
{
    public static function next(): string
    {
        return DB::transaction(function () {
            $setting = HrmSetting::lockForUpdate()->firstOrFail();

            do {
                $setting->employee_seq++;
                $number = 'P'.str_pad((string) $setting->employee_seq, 5, '0', STR_PAD_LEFT);
            } while (HrmEmployee::where('employee_number', $number)->exists());

            $setting->save();

            return $number;
        });
    }
}
