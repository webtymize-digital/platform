<?php

namespace Modules\Crm\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kişi: bir şirkete bağlı olabilir ya da bağımsız (bireysel müşteri) olabilir. */
class Contact extends Model
{
    use BelongsToOrganization;

    protected $table = 'crm_contacts';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['labels' => 'array', 'archived_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_membership_id');
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
