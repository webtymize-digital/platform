<?php

namespace Modules\Hrm\Support;

use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Modules\Hrm\Models\HrmEmployee;

/** API için personel kapsamı: anahtarın kapsamına izin verdiği veri firma genelidir (firma sınırı global scope + RLS ile korunur). */
class ApiEmployeeAccess extends EmployeeAccess
{
    public function __construct(HrmAccess $access, CurrentOrganization $current)
    {
        parent::__construct($access, $current);
    }

    public function own(): ?HrmEmployee
    {
        return null;
    }

    public function seesAll(): bool
    {
        return true;
    }

    public function query(): Builder
    {
        return HrmEmployee::query();
    }
}
