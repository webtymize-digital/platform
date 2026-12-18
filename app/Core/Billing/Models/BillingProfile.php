<?php

namespace App\Core\Billing\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Firmanın fatura bilgileri (bireysel veya kurumsal). Firma başına tek kayıt. */
class BillingProfile extends Model
{
    use BelongsToOrganization;

    public const TYPE_INDIVIDUAL = 'individual';
    public const TYPE_CORPORATE = 'corporate';

    public const TYPE_LABELS = [
        self::TYPE_INDIVIDUAL => 'Bireysel',
        self::TYPE_CORPORATE => 'Kurumsal',
    ];

    protected $fillable = [
        'organization_id', 'type', 'first_name', 'last_name', 'company_title', 'tax_number', 'tax_office',
        'city', 'district', 'address', 'postal_code', 'country', 'email',
    ];

    public function isCorporate(): bool
    {
        return $this->type === self::TYPE_CORPORATE;
    }

    public function displayName(): string
    {
        return $this->isCorporate() ? (string) $this->company_title : trim($this->first_name.' '.$this->last_name);
    }
}
