<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Eğitim belgesi (sunum, doküman). Dosya özel diskte durur. */
class HrmTrainingFile extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_training_files';

    protected $guarded = ['id', 'organization_id'];

    public function training(): BelongsTo
    {
        return $this->belongsTo(HrmTraining::class, 'training_id');
    }
}
