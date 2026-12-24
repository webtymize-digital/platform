<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Firmanın İK ayarları: hangi modül ve özellikler açık. Firma başına tek kayıt. */
class HrmSetting extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_settings';

    protected $fillable = ['organization_id', 'modules', 'features', 'personnel_number_mode', 'leave_defaults_seeded', 'document_defaults_seeded', 'salary_defaults_seeded', 'process_defaults_seeded', 'attendance_defaults_seeded', 'candidate_retention_months', 'review_results_visibility', 'certificate_reminder_days'];

    protected function casts(): array
    {
        return ['modules' => 'array', 'features' => 'array'];
    }
}
