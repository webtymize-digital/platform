<?php

namespace Modules\Crm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Potansiyel ve fırsat formlarında bir alanın zorunlu ya da gizli olması (firma başına). */
class FieldRule extends Model
{
    use BelongsToOrganization;

    protected $table = 'crm_field_rules';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['required' => 'boolean', 'hidden' => 'boolean'];
    }
}
