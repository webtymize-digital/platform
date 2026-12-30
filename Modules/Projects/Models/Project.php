<?php

namespace Modules\Projects\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Proje: yönetici, üyeler, panolar. Arşivlenir ya da silinir; durum ve öncelik özelleştirilebilir değerlerdir. */
class Project extends Model
{
    use BelongsToOrganization;

    public const STATUS_LABELS = ['planning' => 'Planlanıyor', 'active' => 'Devam Ediyor', 'done' => 'Tamamlandı', 'cancelled' => 'İptal Edildi'];
    public const PRIORITY_LABELS = ['low' => 'Düşük', 'normal' => 'Normal', 'high' => 'Yüksek', 'urgent' => 'Acil'];
    public const COLORS = ['#2F2A6B', '#E8590C', '#1E7D4F', '#1C7ED6', '#C2255C', '#7048E8', '#0B7285', '#F08C00'];

    protected $table = 'projects_projects';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'archived_at' => 'datetime'];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'manager_membership_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class, 'project_id');
    }

    public function boards(): HasMany
    {
        return $this->hasMany(ProjectBoard::class, 'project_id')->orderBy('position')->orderBy('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class, 'project_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ProjectActivity::class, 'project_id')->latest('id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function priorityLabel(): string
    {
        return self::PRIORITY_LABELS[$this->priority] ?? $this->priority;
    }
}
