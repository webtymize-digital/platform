<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bir personelin işe başlama (onboarding) ya da işten ayrılma (offboarding) süreci. */
class HrmProcess extends Model
{
    use BelongsToOrganization;

    public const ONBOARDING = 'onboarding';
    public const OFFBOARDING = 'offboarding';

    public const KINDS = [self::ONBOARDING => 'İşe başlama', self::OFFBOARDING => 'İşten ayrılma'];

    public const OPEN = 'open';
    public const DONE = 'done';
    public const CANCELLED = 'cancelled';

    public const STATUS_LABELS = [self::OPEN => 'Devam ediyor', self::DONE => 'Tamamlandı', self::CANCELLED => 'İptal edildi'];

    protected $table = 'hrm_processes';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['process_date' => 'date', 'completed_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }

    public function handover(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'handover_employee_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(HrmProcessTask::class, 'process_id')->orderBy('sort')->orderBy('id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(HrmProcessAsset::class, 'process_id')->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /** Yüzde olarak ilerleme (görev yoksa 0). Listelerde withCount ile gelen değerler kullanılır. */
    public function progress(): int
    {
        $total = $this->tasks_count ?? $this->tasks->count();
        $done = $this->done_tasks_count ?? $this->tasks->where('is_done', true)->count();

        return $total > 0 ? (int) round($done * 100 / $total) : 0;
    }
}
