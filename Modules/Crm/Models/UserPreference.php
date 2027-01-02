<?php

namespace Modules\Crm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Kullanıcının CRM bildirim tercihleri (firma başına). */
class UserPreference extends Model
{
    use BelongsToOrganization;

    protected $table = 'crm_user_preferences';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['notify_task_assigned' => 'boolean', 'notify_task_reminder' => 'boolean', 'notify_mail' => 'boolean'];
    }

    /** Kaydı varsa onu, yoksa varsayılanlarla (kaydetmeden) döndürür. */
    public static function forMembership(int $membershipId): self
    {
        return static::where('membership_id', $membershipId)->first()
            ?? new static(['membership_id' => $membershipId, 'notify_task_assigned' => true, 'notify_task_reminder' => true, 'notify_mail' => false]);
    }
}
