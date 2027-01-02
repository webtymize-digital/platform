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
        return [
            'notify_task_assigned' => 'boolean', 'notify_task_reminder' => 'boolean', 'notify_mail' => 'boolean',
            'notify_task_overdue' => 'boolean', 'notify_record_assigned' => 'boolean', 'notify_record_change' => 'boolean',
            'smtp_password' => 'encrypted',
        ];
    }

    protected $hidden = ['smtp_password'];

    public function hasSmtp(): bool
    {
        return $this->smtp_host !== null && $this->smtp_host !== '' && $this->smtp_password !== null;
    }

    /** Kaydı varsa onu, yoksa varsayılanlarla (kaydetmeden) döndürür. */
    public static function forMembership(int $membershipId): self
    {
        return static::where('membership_id', $membershipId)->first()
            ?? new static(['membership_id' => $membershipId, 'notify_task_assigned' => true, 'notify_task_reminder' => true, 'notify_mail' => false,
                'notify_task_overdue' => true, 'notify_record_assigned' => true, 'notify_record_change' => true]);
    }
}
