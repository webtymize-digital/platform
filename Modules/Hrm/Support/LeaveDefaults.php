<?php

namespace Modules\Hrm\Support;

use Modules\Hrm\Models\HrmLeaveType;

/** İzin modülü ilk açıldığında hazır izin türlerini bir kez oluşturur (sonra silinseler de geri gelmez). */
final class LeaveDefaults
{
    public static function ensure(HrmSettings $settings): void
    {
        if (! $settings->moduleEnabled('izin')) {
            return;
        }

        $row = $settings->row();

        if ($row->leave_defaults_seeded) {
            return;
        }

        $defaults = [
            ['name' => 'Yıllık izin', 'is_paid' => true, 'accrual' => 'seniority', 'seniority_tiers' => LeaveCalculator::DEFAULT_TIERS],
            ['name' => 'Mazeret izni', 'is_paid' => true, 'accrual' => 'unlimited'],
            ['name' => 'Raporlu (hastalık) izin', 'is_paid' => true, 'accrual' => 'unlimited'],
            ['name' => 'Doğum izni', 'is_paid' => true, 'accrual' => 'unlimited'],
            ['name' => 'Evlilik izni', 'is_paid' => true, 'accrual' => 'fixed', 'annual_days' => 3],
            ['name' => 'Ölüm izni', 'is_paid' => true, 'accrual' => 'fixed', 'annual_days' => 3],
            ['name' => 'Ücretsiz izin', 'is_paid' => false, 'accrual' => 'unlimited'],
        ];

        foreach ($defaults as $d) {
            HrmLeaveType::firstOrCreate(['name' => $d['name']], $d + ['is_active' => true]);
        }

        $row->forceFill(['leave_defaults_seeded' => true])->save();
    }
}
