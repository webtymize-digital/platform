<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Geri bildirim, gelişim önerisi ya da değerlendirme görüşmesi notu. */
class HrmFeedback extends Model
{
    use BelongsToOrganization;

    public const KINDS = ['feedback' => 'Geri bildirim', 'suggestion' => 'Gelişim önerisi', 'meeting' => 'Değerlendirme görüşmesi'];

    protected $table = 'hrm_feedbacks';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['meeting_date' => 'date', 'visible_to_employee' => 'boolean'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'author_employee_id');
    }
}
