<?php

namespace Modules\Hrm\Support;

use Modules\Hrm\Models\HrmWorkSchedule;

/** Devam modülü ilk açıldığında hazır bir "Standart" çalışma düzeni oluşturur (bir kez). */
final class AttendanceDefaults
{
    public static function ensure(HrmSettings $settings): void
    {
        if (! $settings->moduleEnabled('devam')) {
            return;
        }

        $row = $settings->row();
        if ($row->attendance_defaults_seeded) {
            return;
        }

        HrmWorkSchedule::firstOrCreate(['name' => 'Standart (Pzt–Cum 09:00–18:00)'], [
            'work_days' => [1, 2, 3, 4, 5], 'start_time' => '09:00', 'end_time' => '18:00',
            'break_minutes' => 60, 'break_paid' => false, 'grace_minutes' => 10, 'is_default' => true, 'is_active' => true,
        ]);

        $row->forceFill(['attendance_defaults_seeded' => true])->save();
    }
}
