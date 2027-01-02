<?php

namespace Modules\Crm\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Şirket: müşteri, iş ortağı, tedarikçi vb. Arşivlenir ya da silinir (bağlı kişiler silinmez). */
class Company extends Model
{
    use BelongsToOrganization;

    protected $table = 'crm_companies';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['labels' => 'array', 'archived_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CrmOption::class, 'category_id');
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(CrmOption::class, 'sector_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_membership_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'company_id');
    }
}
