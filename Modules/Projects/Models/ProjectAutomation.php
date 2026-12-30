<?php

namespace Modules\Projects\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Otomasyon kuralı: tetikleyici (olay) + eylem. Proje yöneticisi tanımlar. */
class ProjectAutomation extends Model
{
    use BelongsToOrganization;

    public const TRIGGERS = [
        'moved' => 'Görev bir sütuna taşınınca',
        'done' => 'Görev tamamlanınca',
        'priority' => 'Görevin önceliği değişince',
        'assigned' => 'Göreve biri atanınca',
    ];
    public const ACTIONS = [
        'notify_manager' => 'Proje yöneticisine bildirim gönder',
        'notify_assignee' => 'Görevin sorumlusuna bildirim gönder',
        'notify_member' => 'Seçilen üyeye bildirim gönder',
        'set_priority' => 'Önceliği değiştir',
        'assign' => 'Seçilen üyeye ata',
        'add_label' => 'Etiket ekle',
    ];
    public const MAX_PER_PROJECT = 20;

    protected $table = 'projects_automations';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}
