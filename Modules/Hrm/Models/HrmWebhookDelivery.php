<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrmWebhookDelivery extends Model
{
    use BelongsToOrganization;

    public const MAX_ATTEMPTS = 5;

    public const STATUS_LABELS = ['pending' => 'Bekliyor', 'success' => 'Teslim edildi', 'failed' => 'Başarısız'];

    protected $table = 'hrm_webhook_deliveries';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'delivered_at' => 'datetime'];
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(HrmWebhook::class, 'webhook_id');
    }
}
