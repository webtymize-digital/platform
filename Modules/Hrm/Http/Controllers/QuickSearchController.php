<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Memberships\Models\Membership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;

/**
 * Üstteki genel arama: personel, departmanlar ve (yöneticiye) kullanıcılar.
 * Personel yalnızca kullanıcının kapsamındaki kayıtlardan aranır; e-posta yalnızca iletişim yetkisi olana gösterilir.
 */
class QuickSearchController
{
    public function __construct(private HrmAccess $access, private EmployeeAccess $scope) {}

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2 || mb_strlen($q) > 80) {
            return response()->json(['results' => []]);
        }

        $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $out = [];

        if ($this->access->can('personel.view')) {
            $canContact = $this->access->can('alan.iletisim');
            $people = $this->scope->query()->whereNull('archived_at')->where('status', 'active')
                ->where(function ($w) use ($like, $op, $canContact) {
                    $w->where('first_name', $op, $like)->orWhere('last_name', $op, $like)->orWhere('employee_number', $op, $like)
                        ->orWhereRaw("(first_name || ' ' || last_name) {$op} ?", [$like]);
                    if ($canContact) {
                        $w->orWhere('email', $op, $like);
                    }
                })
                ->orderBy('first_name')->limit(8)->get();
            foreach ($people as $e) {
                $out[] = ['group' => 'Personel', 'label' => $e->fullName(), 'sub' => $e->employee_number, 'url' => route('hrm.personel.show', ['employee' => $e->id])];
            }
        }

        if ($this->access->can('organizasyon.view')) {
            foreach (HrmDepartment::where('is_active', true)->where('name', $op, $like)->orderBy('name')->limit(5)->get() as $d) {
                $out[] = ['group' => 'Departman', 'label' => $d->name, 'sub' => '', 'url' => route('hrm.organizasyon.edit', ['department' => $d->id])];
            }
        }

        if (Gate::forUser($request->user('web'))->allows('members.view')) {
            $members = Membership::with('user:id,name,email')
                ->whereHas('user', fn ($u) => $u->where('name', $op, $like)->orWhere('email', $op, $like))
                ->limit(5)->get();
            foreach ($members as $m) {
                $out[] = ['group' => 'Kullanıcı', 'label' => $m->user->name, 'sub' => $m->user->email, 'url' => route('members.index')];
            }
        }

        return response()->json(['results' => $out]);
    }
}
