<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Kaydedilmiş özel rapor tanımı. Veri saklanmaz; her açılışta görüntüleyenin yetkisi ve kapsamıyla yeniden hesaplanır. */
class HrmSavedReport extends Model
{
    use BelongsToOrganization;

    public const RANGES = ['30d' => 'Son 30 gün', '90d' => 'Son 90 gün', 'year' => 'Bu yıl', 'last_year' => 'Geçen yıl', 'custom' => 'Özel tarih aralığı'];

    public const SCHEDULES = ['none' => 'Gönderme', 'weekly' => 'Her pazartesi', 'monthly' => 'Her ayın 1’i'];

    protected $table = 'hrm_saved_reports';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['date_from' => 'date', 'date_to' => 'date', 'recipient_user_ids' => 'array', 'last_sent_at' => 'datetime'];
    }
}
