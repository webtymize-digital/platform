<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Devamsızlık kaydı (izinsiz gelmeme, geç gelme, erken çıkma). */
class HrmAbsence extends Model
{
    use BelongsToOrganization;

    public const KINDS = ['izinsiz' => 'İzinsiz gelmedi', 'gec' => 'Geç geldi', 'erken' => 'Erken çıktı'];

    protected $table = 'hrm_absences';

    protected $fillable = ['organization_id', 'employee_id', 'date', 'kind', 'note', 'recorded_by_user_id'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }
}
