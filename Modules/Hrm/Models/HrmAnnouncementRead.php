<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class HrmAnnouncementRead extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $table = 'hrm_announcement_reads';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
