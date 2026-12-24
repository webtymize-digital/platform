<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class HrmProcessTemplateItem extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $table = 'hrm_process_template_items';

    protected $fillable = ['organization_id', 'template_id', 'title', 'responsible', 'due_days', 'sort'];
}
