<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Adaya eklenen özgeçmiş ve belgeler. Dosya özel diskte durur, yalnızca İK rotasıyla indirilir. */
class HrmCandidateFile extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_candidate_files';

    protected $guarded = ['id', 'organization_id'];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(HrmCandidate::class, 'candidate_id');
    }
}
