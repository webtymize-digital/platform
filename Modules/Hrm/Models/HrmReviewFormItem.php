<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Gösterge setindeki bir anahtar performans göstergesi; öz ya da yönetici değerlendirmesine aittir. */
class HrmReviewFormItem extends Model
{
    use BelongsToOrganization;

    public const KINDS = ['self' => 'Öz değerlendirme', 'manager' => 'Yönetici değerlendirmesi'];

    public $timestamps = false;

    protected $table = 'hrm_review_form_items';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }
}
