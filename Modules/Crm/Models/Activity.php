<?php

namespace Modules\Crm\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Aktivite: bir kaydın zaman çizelgesindeki arama, e-posta, toplantı, not ya da diğer girdisi. */
class Activity extends Model
{
    use BelongsToOrganization;

    public const TYPES = ['call' => 'Arama', 'email' => 'E-posta', 'meeting' => 'Toplantı', 'note' => 'Not', 'other' => 'Diğer'];

    protected $table = 'crm_activities';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'created_by_membership_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
