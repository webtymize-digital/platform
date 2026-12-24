<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Eğitim kategorisi. */
class HrmTrainingCategory extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_training_categories';

    protected $guarded = ['id', 'organization_id'];

    public function trainings(): HasMany
    {
        return $this->hasMany(HrmTraining::class, 'category_id');
    }
}
