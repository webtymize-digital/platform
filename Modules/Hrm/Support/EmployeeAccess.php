<?php

namespace Modules\Hrm\Support;

use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;

/**
 * Kullanıcının hangi personel kayıtlarını görebildiği (rol kapsamı):
 *   all        → tüm personel
 *   department → kendi departmanı ve alt departmanları (kullanıcının personel kaydı gerekir)
 *   self       → yalnızca kendi kaydı
 * Kapsam dışındaki kayıt "yok" sayılır (404): varlığı bile sızdırılmaz.
 */
class EmployeeAccess
{
    private bool $ownLoaded = false;

    private ?HrmEmployee $own = null;

    public function __construct(private HrmAccess $access, private CurrentOrganization $current) {}

    public function forget(): void
    {
        $this->ownLoaded = false;
        $this->own = null;
    }

    /** Giriş yapan kullanıcının kendi personel kaydı (hesap bağlıysa). */
    public function own(): ?HrmEmployee
    {
        if (! $this->ownLoaded) {
            $membership = $this->current->membership();
            $this->own = $membership ? HrmEmployee::where('membership_id', $membership->id)->first() : null;
            $this->ownLoaded = true;
        }

        return $this->own;
    }

    public function seesAll(): bool
    {
        return $this->access->scope() === 'all';
    }

    /** Kapsama göre sınırlanmış personel sorgusu. */
    public function query(): Builder
    {
        $query = HrmEmployee::query();

        switch ($this->access->scope()) {
            case 'all':
                return $query;

            case 'department':
                $department = $this->own()?->department_id;

                if ($department === null) {
                    return $query->whereRaw('1 = 0');
                }

                $ids = array_merge([$department], HrmDepartment::find($department)?->descendantIds() ?? []);

                return $query->whereIn('department_id', $ids);

            default:
                $own = $this->own();

                return $own ? $query->whereKey($own->id) : $query->whereRaw('1 = 0');
        }
    }

    public function find(int $id): HrmEmployee
    {
        return $this->query()->findOrFail($id);
    }
}
