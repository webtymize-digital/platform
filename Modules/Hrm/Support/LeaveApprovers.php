<?php

namespace Modules\Hrm\Support;

use App\Core\Memberships\Models\Membership;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;

/**
 * Bir izin talebini onaylayabilecek kullanıcılar.
 * Her üyelik için, o kullanıcı giriş yapmış gibi aynı yetki hesabı (HrmAccess) çalıştırılır;
 * böylece ekrandaki onay kuralıyla bildirim kuralı birbirinden ayrılmaz:
 *  - izin.approve yetkisi (ve açık izin modülü) şart
 *  - kapsam "tüm personel" ise herkesin talebi, "departman" ise yalnızca kendi departmanı ve altındakiler
 *  - kapsamı yalnızca kendisi olanlar onaylayamaz
 *  - yönetici olmayan kimse kendi talebinin onaylayıcısı sayılmaz
 */
class LeaveApprovers
{
    public function __construct(private HrmSettings $settings) {}

    /** @return Collection<int, User> */
    public function for(HrmLeaveRequest $leave, ?int $exceptUserId = null): Collection
    {
        $organization = app(CurrentOrganization::class)->getOrFail();
        $employee = HrmEmployee::find($leave->employee_id);

        if (! $employee) {
            return collect();
        }

        $users = collect();

        foreach (Membership::with('user')->get() as $membership) {
            if (! $membership->isActive() || ! $membership->user || $membership->user_id === $exceptUserId) {
                continue;
            }

            $isStaff = ! in_array($membership->role, [Membership::ROLE_OWNER, Membership::ROLE_ADMIN], true);
            if ($isStaff && ! ProductAccess::where('membership_id', $membership->id)->where('product_key', 'hrm')->exists()) {
                continue;
            }

            $current = new CurrentOrganization();
            $current->set($organization);
            $current->setMembership($membership);
            $access = new HrmAccess($current, $this->settings);

            if (! $access->can('izin.approve') || $access->scope() === 'self') {
                continue;
            }

            if ($employee->membership_id === $membership->id && ! $access->isAdmin()) {
                continue;
            }

            if ($access->scope() === 'department' && ! $this->inOwnDepartment($membership, $employee)) {
                continue;
            }

            $users->put($membership->user->id, $membership->user);
        }

        return $users->values();
    }

    private function inOwnDepartment(Membership $membership, HrmEmployee $employee): bool
    {
        $own = HrmEmployee::where('membership_id', $membership->id)->value('department_id');

        if ($own === null || $employee->department_id === null) {
            return false;
        }

        $ids = array_merge([$own], HrmDepartment::find($own)?->descendantIds() ?? []);

        return in_array($employee->department_id, $ids, true);
    }
}
