<?php

namespace Modules\Projects\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Kullanıcının Projects bildirim tercihleri ve ana sayfada gizlediği kartlar (firma başına). */
class ProjectUserPreference extends Model
{
    use BelongsToOrganization;

    /** Ana sayfa kartları: anahtar => ad */
    public const CARDS = [
        'stats' => 'Özet sayıları',
        'mine' => 'Görevlerim',
        'soon' => 'Bu hafta teslim',
        'progress' => 'Proje ilerlemesi',
        'projects' => 'Projelerim',
        'activity' => 'Son hareketler',
    ];

    protected $table = 'projects_user_preferences';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return [
            'notify_assigned' => 'boolean', 'notify_commented' => 'boolean', 'notify_due' => 'boolean',
            'notify_added' => 'boolean', 'notify_mail' => 'boolean', 'hidden_cards' => 'array',
        ];
    }

    /** Kaydı varsa onu, yoksa varsayılanlarla (kaydetmeden) döndürür. */
    public static function forMembership(int $membershipId): self
    {
        return static::where('membership_id', $membershipId)->first()
            ?? new static(['membership_id' => $membershipId, 'notify_assigned' => true, 'notify_commented' => true, 'notify_due' => true, 'notify_added' => true, 'notify_mail' => false, 'due_days' => 2, 'hidden_cards' => []]);
    }

    public function hides(string $card): bool
    {
        return in_array($card, $this->hidden_cards ?? [], true);
    }
}
