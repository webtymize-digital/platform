<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrmWebhook extends Model
{
    use BelongsToOrganization;

    public const EVENTS = [
        'personel.olusturuldu' => 'Personel eklendi',
        'personel.guncellendi' => 'Personel bilgisi değişti',
        'personel.ayrildi' => 'Personel işten ayrıldı',
        'izin.talep_edildi' => 'İzin talep edildi',
        'izin.onaylandi' => 'İzin onaylandı',
        'izin.reddedildi' => 'İzin reddedildi',
        'izin.iptal_edildi' => 'İzin iptal edildi',
    ];

    public const MAX_FAILURES = 15;

    protected $table = 'hrm_webhooks';

    protected $guarded = ['id', 'organization_id'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'events' => 'array', 'is_active' => 'boolean'];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(HrmWebhookDelivery::class, 'webhook_id');
    }
}
