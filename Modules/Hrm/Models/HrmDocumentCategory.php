<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Belge kategorisi (Kimlik, Sözleşme…). Hassas kategorideki belgeleri yalnızca "hassas belge" yetkisi olanlar görür. */
class HrmDocumentCategory extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_document_categories';

    protected $fillable = ['organization_id', 'name', 'is_sensitive', 'is_active'];

    protected function casts(): array
    {
        return ['is_sensitive' => 'boolean', 'is_active' => 'boolean'];
    }
}
