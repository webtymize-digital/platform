<?php

namespace Modules\Crm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Basit e-posta şablonu. Metinde {ad}, {soyad}, {sirket}, {gonderen} yer tutucuları kullanılabilir. */
class EmailTemplate extends Model
{
    use BelongsToOrganization;

    protected $table = 'crm_email_templates';

    protected $guarded = ['id', 'organization_id'];
}
