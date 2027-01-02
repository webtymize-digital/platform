<?php

namespace Modules\Crm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class AnnouncementRead extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $table = 'crm_announcement_reads';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
