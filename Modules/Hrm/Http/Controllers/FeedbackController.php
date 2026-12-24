<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmFeedback;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;

/**
 * Modül 8: geri bildirim, gelişim önerisi ve düzenli değerlendirme görüşmeleri (özellik: geri_bildirim). Rota: /ik/performans/geri-bildirim
 *
 *  - Kaydı yazan, alıcı (görünür bırakıldıysa) ve alıcının kapsamındaki yöneticiler görür. Kapsamı "yalnız kendisi" olan, başkasının kaydını görmez.
 *  - Çalışan, yöneticisi hakkında geri bildirim verebilir (yalnızca "geri bildirim" türü). Gelişim önerisi ve görüşme notu için güncelleme yetkisi gerekir.
 *  - Kayıtlar silinmez; yazan ya da yönetim silebilir.
 */
class FeedbackController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');

        $kind = (string) $request->query('tur', 'all');
        $kind = array_key_exists($kind, HrmFeedback::KINDS) ? $kind : 'all';
        $query = $this->visible()->with(['employee', 'author'])->orderByDesc('id');
        if ($kind !== 'all') {
            $query->where('kind', $kind);
        }
        if ($employeeId = (int) $request->query('personel', 0)) {
            $query->where('employee_id', $employeeId);
        }

        $own = $this->scope->own();

        return view('hrm::performans.feedback', [
            'rows' => $query->paginate(25)->withQueryString(), 'kind' => $kind,
            'canCreate' => $this->access->can('performans.create'),
            'targets' => $this->targets(),
            'kinds' => $this->allowedKinds(),
            'ownId' => $own?->id,
            'manage' => $this->manage(),
            'userId' => $request->user('web')->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'performans.create');

        $kinds = $this->allowedKinds();
        $data = $request->validate([
            'employee_id' => ['required', 'integer'], 'kind' => ['required', Rule::in(array_keys($kinds))],
            'body' => ['required', 'string', 'max:5000'], 'meeting_date' => ['nullable', 'date'], 'visible_to_employee' => ['nullable', 'boolean'],
        ], ['employee_id.required' => 'Kişi seçin.', 'body.required' => 'Metni yazın.', 'kind.in' => 'Bu türde kayıt oluşturamazsınız.']);

        $target = $this->targets()->firstWhere('id', (int) $data['employee_id']);
        if (! $target) {
            throw ValidationException::withMessages(['employee_id' => 'Bu kişi için kayıt oluşturamazsınız.']);
        }

        $own = $this->scope->own();
        $f = HrmFeedback::create([
            'employee_id' => $target->id, 'kind' => $data['kind'], 'body' => trim($data['body']),
            'meeting_date' => $data['kind'] === 'meeting' ? (($data['meeting_date'] ?? '') ?: today()->toDateString()) : null,
            'visible_to_employee' => $data['kind'] === 'meeting' ? true : $request->boolean('visible_to_employee', true),
            'author_user_id' => $request->user('web')->id, 'author_employee_id' => $own?->id,
        ]);
        $this->audit->tenant('hrm.employee_changed', "{$target->fullName()} için ".mb_strtolower(HrmFeedback::KINDS[$f->kind]).' kaydı eklendi.', $f, ['tur' => 'geri_bildirim']);

        return back()->with('status', 'Kayıt eklendi.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $f = $this->visible()->findOrFail($id);

        if ($f->author_user_id !== $request->user('web')->id && ! $this->manage()) {
            abort(403);
        }

        $f->delete();
        $this->audit->tenant('hrm.employee_changed', 'Bir geri bildirim kaydı silindi.', null, ['tur' => 'geri_bildirim']);

        return back()->with('status', 'Kayıt silindi.');
    }

    /** Yazanın, (görünür bırakıldıysa) alıcının ve kapsamı olan yöneticilerin görebildiği kayıtlar. */
    private function visible(): Builder
    {
        $userId = auth('web')->id();
        $ownId = $this->scope->own()?->id;
        $query = HrmFeedback::query();

        return $query->where(function ($q) use ($userId, $ownId) {
            $q->where('author_user_id', $userId);
            if ($ownId) {
                $q->orWhere(fn ($r) => $r->where('employee_id', $ownId)->where('visible_to_employee', true));
            }
            if ($this->access->isAdmin() || $this->access->scope() !== 'self') {
                $q->orWhereIn('employee_id', $this->scope->query()->select('id'));
            }
        });
    }

    /** Kayıt açılabilecek kişiler: kapsamdaki personel ve kendi yöneticisi (kendisi hariç). */
    private function targets()
    {
        $own = $this->scope->own();
        $list = $this->access->scope() === 'self' && ! $this->access->isAdmin()
            ? collect()
            : $this->scope->query()->where('status', 'active')->orderBy('first_name')->orderBy('last_name')->limit(1500)->get();

        if ($own?->manager_id && ($manager = HrmEmployee::where('status', 'active')->find($own->manager_id))) {
            $list = $list->push($manager)->unique('id');
        }

        return $own ? $list->reject(fn ($e) => $e->id === $own->id)->values() : $list->values();
    }

    private function allowedKinds(): array
    {
        return $this->access->can('performans.update') ? HrmFeedback::KINDS : ['feedback' => HrmFeedback::KINDS['feedback']];
    }

    private function manage(): bool
    {
        return $this->access->can('performans.update') && ($this->access->isAdmin() || $this->access->scope() === 'all');
    }

    private function gate(): void
    {
        abort_unless($this->settings->featureEnabled('performans', 'geri_bildirim'), 404);
    }
}
