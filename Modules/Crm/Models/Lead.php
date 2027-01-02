<?php

namespace Modules\Crm\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Potansiyel: henüz müşteriye dönüşmemiş ilk temas. Çevrilince kişi/şirket/fırsat oluşur, geçmiş korunur. */
class Lead extends Model
{
    use BelongsToOrganization;

    protected $table = 'crm_leads';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['labels' => 'array', 'converted_at' => 'datetime', 'archived_at' => 'datetime', 'last_contact_on' => 'date', 'next_follow_up_on' => 'date'];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(CrmOption::class, 'source_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(CrmOption::class, 'status_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_membership_id');
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function isConverted(): bool
    {
        return $this->converted_at !== null;
    }
}
