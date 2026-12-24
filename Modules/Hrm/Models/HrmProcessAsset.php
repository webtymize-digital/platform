<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Ayrılan personelden teslim alınacak zimmet (bilgisayar, telefon, kart…). */
class HrmProcessAsset extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_process_assets';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['returned_at' => 'date'];
    }
}
