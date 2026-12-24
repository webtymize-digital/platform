<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Modules\Hrm\Notifications\LeaveDecided;
use Modules\Hrm\Notifications\LeaveRequested;
use Modules\Hrm\Support\LeaveApprovers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Support\LeaveCalculator;

/**
 * Modül 3: izin talepleri, onay ve iptal. Rota: /ik/izin
 *
 * Kurallar:
 *  - Talepler rolün kapsamına göre görünür (tüm personel / kendi departmanı / kendisi); kapsam dışı talep 404 verir.
 *  - Kendi talebini yalnızca İK yöneticisi (admin) onaylayabilir; diğerleri başkasına onaylatır.
 *  - Bakiye hem talep edilirken (bekleyenler dahil) hem onaylanırken kontrol edilir.
 *  - Aynı personelin çakışan (bekleyen/onaylı) talebi olamaz; talepler yıl sonunu aşamaz.
 */
class LeaveRequestController
{
    use AuthorizesHrm;

    public function __construct(
        private HrmAccess $access,
        private EmployeeAccess $scope,
        private HrmSettings $settings,
        private AuditLogger $audit,
    ) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('durum', 'all');
        $status = array_key_exists($status, HrmLeaveRequest::STATUS_LABELS) ? $status : 'all';
        $year = (int) $request->query('yil', 0);
        $term = trim((string) $request->query('q', ''));

        $query = $this->requests()->with(['employee', 'type'])->orderByDesc('start_date')->orderByDesc('id');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($year >= 2000 && $year <= 2100) {
            $query->whereBetween('start_date', ["{$year}-01-01", "{$year}-12-31"]);
        }

        if ($term !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $query->whereHas('employee', function ($e) use ($like, $pattern) {
                $e->where('first_name', $like, $pattern)->orWhere('last_name', $like, $pattern)->orWhere('employee_number', $like, $pattern)
                    ->orWhereRaw("(first_name || ' ' || last_name) {$like} ?", [$pattern]);
            });
        }

        $requests = $query->paginate(25)->withQueryString();

        $isAdmin = $this->access->isAdmin();
        $ownId = $this->scope->own()?->id;
        $canApprove = $this->access->can('izin.approve');
        $canManage = $this->access->can('izin.update');
        $today = Carbon::today();

        foreach ($requests as $r) {
            $own = $ownId !== null && $r->employee_id === $ownId;
            $open = $r->status === HrmLeaveRequest::PENDING;
            $r->can_decide = $canApprove && $open && (! $own || $isAdmin);
            $r->can_cancel = in_array($r->status, [HrmLeaveRequest::PENDING, HrmLeaveRequest::APPROVED], true)
                && ($canManage || ($own && ($open || $r->start_date->gte($today))));
            $r->conflicts = $open ? $this->conflictCount($r) : 0;
        }

        return view('hrm::izin.index', [
            'requests' => $requests,
            'filters' => ['status' => $status, 'year' => $year ?: null, 'q' => $term],
            'pendingCount' => $canApprove ? $this->requests()->where('status', HrmLeaveRequest::PENDING)->count() : 0,
            'canCreate' => $this->access->can('izin.create'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->allow($request, 'izin.create');

        return view('hrm::izin.create', [
            'employees' => $this->requestableEmployees(),
            'types' => HrmLeaveType::where('is_active', true)->orderBy('name')->get(),
            'halfDays' => $this->settings->featureEnabled('izin', 'saatlik'),
            'ownId' => $this->scope->own()?->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request, 'izin.create');

        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'leave_type_id' => ['required', 'integer'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'day_part' => ['nullable', 'in:full,morning,afternoon,hours'],
            'start_time' => ['nullable', 'required_if:day_part,hours', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_if:day_part,hours', 'date_format:H:i', 'after:start_time'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'start_date.required' => 'Başlangıç tarihi gerekli.', 'end_date.required' => 'Bitiş tarihi gerekli.',
            'end_date.after_or_equal' => 'Bitiş tarihi başlangıçtan önce olamaz.', 'start_time.required_if' => 'Başlangıç saatini girin.', 'end_time.required_if' => 'Bitiş saatini girin.', 'end_time.after' => 'Bitiş saati başlangıçtan sonra olmalı.', 'start_time.date_format' => 'Saat SS:DD biçiminde olmalı.', 'end_time.date_format' => 'Saat SS:DD biçiminde olmalı.', 'employee_id.required' => 'Personel seçin.', 'leave_type_id.required' => 'İzin türü seçin.',
        ]);

        $employee = $this->requestableEmployees()->firstWhere('id', (int) $data['employee_id']);
        if (! $employee) {
            throw ValidationException::withMessages(['employee_id' => 'Bu personel için izin talebi oluşturamazsınız.']);
        }

        $type = HrmLeaveType::where('is_active', true)->find((int) $data['leave_type_id']);
        if (! $type) {
            throw ValidationException::withMessages(['leave_type_id' => 'Geçerli bir izin türü seçin.']);
        }

        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end = Carbon::parse($data['end_date'])->startOfDay();
        $part = $data['day_part'] ?? 'full';

        if ($start->year !== $end->year) {
            throw ValidationException::withMessages(['end_date' => 'Talep yıl sonunu aşamaz. Yıl sonunu geçen izni iki ayrı talep olarak girin.']);
        }

        if ($part !== 'full') {
            if (! $this->settings->featureEnabled('izin', 'saatlik') || ! $start->equalTo($end)) {
                throw ValidationException::withMessages(['day_part' => 'Yarım gün izin yalnızca tek bir gün için ve özellik açıkken kullanılabilir.']);
            }
        }

        $days = (float) LeaveCalculator::workingDays($start, $end);
        if ($days <= 0) {
            throw ValidationException::withMessages(['start_date' => 'Seçilen tarihlerde çalışma günü yok (hafta sonu ya da resmi tatil).']);
        }
        if ($part === 'hours') {
            $days = LeaveCalculator::daysFromHours($data['start_time'], $data['end_time']);
        } elseif ($part !== 'full') {
            $days = 0.5;
        }

        if ($this->overlapQuery($employee->id, $start, $end)->exists()) {
            throw ValidationException::withMessages(['start_date' => 'Bu personelin seçilen tarihlerde bekleyen ya da onaylı başka bir izni var.']);
        }

        $this->assertBalance($employee, $type, $start->year, $days, 'pending');

        $leave = HrmLeaveRequest::create([
            'employee_id' => $employee->id, 'leave_type_id' => $type->id,
            'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'day_part' => $part, 'days' => $days,
            'start_time' => $part === 'hours' ? $data['start_time'] : null, 'end_time' => $part === 'hours' ? $data['end_time'] : null,
            'reason' => $data['reason'] ?? null, 'status' => HrmLeaveRequest::PENDING, 'requested_by_user_id' => $request->user('web')->id,
        ]);

        $this->log("{$employee->fullName()} için {$type->name} talebi oluşturuldu ({$this->range($leave)}, ".LeaveCalculator::fmt($days).' gün).', $leave, ['durum' => 'pending']);

        $this->tellApprovers($leave, $employee->fullName(), $request->user('web')->id);

        $message = 'İzin talebi oluşturuldu, onay bekliyor.';
        $others = $this->conflictCount($leave);
        if ($others > 0) {
            $message .= " Dikkat: aynı departmanda bu tarihlerle çakışan {$others} izin/talep var.";
        }

        return redirect()->route('hrm.izin.index')->with('status', $message);
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'izin.approve');
        $leave = $this->findOpen($id);
        $this->assertNotOwnUnlessAdmin($leave);

        $employee = $leave->employee;
        $type = $leave->type;
        $this->assertBalance($employee, $type, $leave->start_date->year, $leave->days, 'approved');

        if ($this->overlapQuery($employee->id, $leave->start_date, $leave->end_date, $leave->id)->where('status', HrmLeaveRequest::APPROVED)->exists()) {
            throw ValidationException::withMessages(['leave' => 'Bu personelin aynı tarihlerde başka bir onaylı izni var.']);
        }

        $note = $request->validate(['decision_note' => ['nullable', 'string', 'max:500']])['decision_note'] ?? null;
        $leave->update(['status' => HrmLeaveRequest::APPROVED, 'decided_by_user_id' => $request->user('web')->id, 'decided_at' => now(), 'decision_note' => $note]);

        $this->log("{$employee->fullName()} için {$type->name} talebi onaylandı ({$this->range($leave)}).", $leave, ['durum' => 'approved']);
        $this->tell($leave, true, $request->user('web')->id);

        return back()->with('status', 'Talep onaylandı.');
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'izin.approve');
        $leave = $this->findOpen($id);
        $this->assertNotOwnUnlessAdmin($leave);

        $note = $request->validate(['decision_note' => ['required', 'string', 'max:500']], ['decision_note.required' => 'Reddetme gerekçesini yazın.'])['decision_note'];
        $leave->update(['status' => HrmLeaveRequest::REJECTED, 'decided_by_user_id' => $request->user('web')->id, 'decided_at' => now(), 'decision_note' => $note]);

        $this->log("{$leave->employee->fullName()} için {$leave->type->name} talebi reddedildi ({$this->range($leave)}).", $leave, ['durum' => 'rejected']);
        $this->tell($leave, false, $request->user('web')->id);

        return back()->with('status', 'Talep reddedildi.');
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $leave = $this->requests()->with(['employee', 'type'])->findOrFail($id);

        if (! in_array($leave->status, [HrmLeaveRequest::PENDING, HrmLeaveRequest::APPROVED], true)) {
            throw ValidationException::withMessages(['leave' => 'Yalnızca bekleyen ya da onaylı talepler iptal edilebilir.']);
        }

        $own = $this->scope->own()?->id === $leave->employee_id;
        $allowed = $this->access->can('izin.update')
            || ($own && $this->access->can('izin.view') && ($leave->status === HrmLeaveRequest::PENDING || $leave->start_date->gte(Carbon::today())));

        abort_unless($allowed, 403, 'Bu talebi iptal etme yetkiniz yok.');

        $leave->update(['status' => HrmLeaveRequest::CANCELLED]);

        $this->log("{$leave->employee->fullName()} için {$leave->type->name} talebi iptal edildi ({$this->range($leave)}).", $leave, ['durum' => 'cancelled']);

        return back()->with('status', 'Talep iptal edildi. Bakiye geri yüklendi.');
    }

    // ── Yardımcılar ──

    /** Kapsamdaki personelin talepleri. */
    private function requests(): Builder
    {
        return HrmLeaveRequest::query()->whereIn('employee_id', $this->scope->query()->select('id'));
    }

    /** Talebi açan kullanıcıya karar bildirimi (bildirim modülü açıksa). Hata kararı bozmaz. */
    private function tell(HrmLeaveRequest $leave, bool $approved, int $deciderId): void
    {
        $recipient = $leave->requested_by_user_id;
        if (! $recipient || $recipient === $deciderId || ! $this->settings->moduleEnabled('bildirim')) {
            return;
        }

        try {
            $user = User::find($recipient);
            $user?->notify(new LeaveDecided(app(CurrentOrganization::class)->getOrFail(), $approved, $leave->type->name, $this->range($leave), $this->settings->featureEnabled('bildirim', 'eposta')));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Yeni talebi onaylayabilecek kişilere bildirim; hata talebi bozmaz. */
    private function tellApprovers(HrmLeaveRequest $leave, string $employeeName, int $requesterId): void
    {
        if (! $this->settings->moduleEnabled('bildirim')) {
            return;
        }

        try {
            $organization = app(CurrentOrganization::class)->getOrFail();
            $mail = $this->settings->featureEnabled('bildirim', 'eposta');
            $range = $this->range($leave);

            foreach (app(LeaveApprovers::class)->for($leave, $requesterId) as $user) {
                try {
                    $user->notify(new LeaveRequested($organization, $employeeName, $range, $mail));
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function findOpen(int $id): HrmLeaveRequest
    {
        $leave = $this->requests()->with(['employee', 'type'])->findOrFail($id);

        if ($leave->status !== HrmLeaveRequest::PENDING) {
            throw ValidationException::withMessages(['leave' => 'Bu talep zaten sonuçlandırılmış.']);
        }

        return $leave;
    }

    private function assertNotOwnUnlessAdmin(HrmLeaveRequest $leave): void
    {
        if ($this->scope->own()?->id === $leave->employee_id && ! $this->access->isAdmin()) {
            throw ValidationException::withMessages(['leave' => 'Kendi talebinizi onaylayamaz ya da reddedemezsiniz.']);
        }
    }

    /** Talep açılabilecek (aktif, arşivde olmayan) personel: kapsama göre. Kendi kapsamlı kullanıcı yalnızca kendisi. */
    private function requestableEmployees()
    {
        return $this->scope->query()->where('status', HrmEmployee::STATUS_ACTIVE)->whereNull('archived_at')
            ->orderBy('first_name')->orderBy('last_name')->limit(1000)->get();
    }

    private function overlapQuery(int $employeeId, Carbon $start, Carbon $end, ?int $ignoreId = null): Builder
    {
        $q = HrmLeaveRequest::where('employee_id', $employeeId)
            ->whereIn('status', [HrmLeaveRequest::PENDING, HrmLeaveRequest::APPROVED])
            ->where('start_date', '<=', $end->toDateString())->where('end_date', '>=', $start->toDateString());

        return $ignoreId ? $q->where('id', '!=', $ignoreId) : $q;
    }

    /**
     * Sınırlı türlerde kalan hak yetersizse hata verir.
     * $mode pending: bekleyenler de düşer; approved: yalnızca onaylılar düşer (kendi talebi hariç).
     */
    private function assertBalance(HrmEmployee $employee, HrmLeaveType $type, int $year, float $days, string $mode): void
    {
        if (! $type->isLimited()) {
            return;
        }

        $s = LeaveCalculator::summary(collect([$employee]), collect([$type]), $year)[$employee->id][$type->id];

        $used = $s['used'] + ($mode === 'pending' ? $s['pending'] : 0.0);

        $remaining = ($s['entitled'] ?? 0.0) - $used;

        if ($days > $remaining + 0.0001) {
            throw ValidationException::withMessages(['leave_type_id' => "{$type->name} için {$year} yılında yeterli hak yok. Kalan: ".LeaveCalculator::fmt(max($remaining, 0.0)).' gün, istenen: '.LeaveCalculator::fmt($days).' gün.']);
        }
    }

    /** Aynı departmandaki diğer personelin çakışan (bekleyen/onaylı) izin sayısı. */
    private function conflictCount(HrmLeaveRequest $leave): int
    {
        $department = $leave->employee?->department_id;

        if ($department === null) {
            return 0;
        }

        return HrmLeaveRequest::whereIn('status', [HrmLeaveRequest::PENDING, HrmLeaveRequest::APPROVED])
            ->where('id', '!=', $leave->id)->where('employee_id', '!=', $leave->employee_id)
            ->where('start_date', '<=', $leave->end_date->toDateString())->where('end_date', '>=', $leave->start_date->toDateString())
            ->whereIn('employee_id', HrmEmployee::where('department_id', $department)->select('id'))
            ->count();
    }

    private function range(HrmLeaveRequest $l): string
    {
        return $l->start_date->format('d.m.Y').($l->end_date->equalTo($l->start_date) ? '' : ' - '.$l->end_date->format('d.m.Y'));
    }

    private function log(string $description, HrmLeaveRequest $leave, array $details): void
    {
        $this->audit->tenant('hrm.leave_changed', $description, $leave, ['tur' => 'talep'] + $details);
    }
}
