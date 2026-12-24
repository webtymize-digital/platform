<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Eğitim değerlendirme anketi yanıtı. Ekranlarda katılımcı adı gösterilmez. */
class HrmTrainingSurvey extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_training_surveys';

    protected $guarded = ['id', 'organization_id'];
}
