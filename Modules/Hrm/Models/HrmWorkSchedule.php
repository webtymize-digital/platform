<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Çalışma düzeni: çalışılan günler, mesai saatleri, mola ve tolerans. Bitiş saati başlangıçtan küçükse gece vardiyasıdır. */
class HrmWorkSchedule extends Model
{
    use BelongsToOrganization;

    public const DAYS = [1 => 'Pazartesi', 2 => 'Salı', 3 => 'Çarşamba', 4 => 'Perşembe', 5 => 'Cuma', 6 => 'Cumartesi', 7 => 'Pazar'];

    protected $table = 'hrm_work_schedules';

    protected $fillable = ['organization_id', 'name', 'work_days', 'start_time', 'end_time', 'break_minutes', 'break_paid', 'grace_minutes', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['work_days' => 'array', 'break_paid' => 'boolean', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function isOvernight(): bool
    {
        return $this->end_time <= $this->start_time;
    }

    /** Günlük planlanan süre (dakika); ücretsiz mola düşülür. */
    public function expectedMinutes(): int
    {
        [$sh, $sm] = array_map('intval', explode(':', $this->start_time));
        [$eh, $em] = array_map('intval', explode(':', $this->end_time));
        $span = ($eh * 60 + $em) - ($sh * 60 + $sm);
        if ($span <= 0) {
            $span += 1440;
        }

        return max(0, $span - ($this->break_paid ? 0 : (int) $this->break_minutes));
    }

    public function worksOn(int $isoDay): bool
    {
        return in_array($isoDay, array_map('intval', $this->work_days ?? []), true);
    }

    public function daysLabel(): string
    {
        $days = array_map('intval', $this->work_days ?? []);
        sort($days);

        return implode(', ', array_map(fn ($d) => mb_substr(self::DAYS[$d] ?? '?', 0, 3), $days));
    }
}
