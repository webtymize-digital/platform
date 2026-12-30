<?php

namespace Modules\Projects\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Projeye üye olan firma kullanıcısı ve projedeki rolü (yönetici | üye | görüntüleyici). */
class ProjectMember extends Model
{
    use BelongsToOrganization;

    public const ROLE_LABELS = ['manager' => 'Proje Yöneticisi', 'member' => 'Ekip Üyesi', 'viewer' => 'Görüntüleyici'];

    protected $table = 'projects_members';

    protected $guarded = ['id', 'organization_id'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? $this->role;
    }
}
