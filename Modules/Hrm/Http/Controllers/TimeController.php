<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmTimeEntry;
use Modules\Hrm\Models\HrmTimeEntryLog;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;

/**
 * Modül 4: giriş/çıkış kayıtları. Rota: /ik/devam
 *
 *  - Web'den giriş/çıkış yalnızca kişinin kendi personel kaydı için yapılır ve doğrudan onaylıdır.
 *  - Elle kayıt (devam.create) ve düzeltme (devam.update) gerekçe ister; onay yetkisi (devam.approve) olmayan ya da kendi kaydını giren
 *    kişinin kaydı yönetici onayına düşer. Kendi kaydını yalnızca yönetici (admin) onaylayabilir.
 *  - Her değişiklik (kim, eski/yeni saat, gerekçe) silinmeyen geçmişe yazılır; kayıt silinmez, hatalıysa reddedilir.
 *  - Kayıtlar rolün kapsamına göre görünür; kapsam dışı kayıt 404 verir.
 */
class TimeController
{
    use AuthorizesHrm;

    /** Çıkışı girilmemiş bir girişin "unutulmuş" sayılacağı süre (saat). */
    private const STALE_HOURS = 16;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $from = $this->date((string) $request->query('baslangic', ''), Carbon::today()->startOfMonth());
        $to = $this->date((string) $request->query('bitis', ''), Carbon::today());
        $status = (string) $request->query('durum', 'all');
        $status = array_key_exists($status, HrmTimeEntry::STATUS_LABELS) ? $status : 'all';

        $query = $this->entries()->with('employee')->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])->orderByDesc('clock_in')->orderByDesc('id');
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $own = $this->scope->own();
        $openEntry = $own ? $this->openEntryFor($own) : null;
        $canApprove = $this->access->can('devam.approve');
        $ownId = $own?->id;
        $entries = $query->paginate(30)->withQueryString();

        foreach ($entries as $en) {
            $en->can_decide = $canApprove && $en->status === HrmTimeEntry::PENDING && ($en->employee_id !== $ownId || $this->access->isAdmin());
            $en->can_edit = $this->access->can('devam.update') && $en->status !== HrmTimeEntry::REJECTED;
        }

        return view('hrm::devam.index', [
            'entries' => $entries,
            'own' => $own,
            'openEntry' => $openEntry,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'status' => $status],
            'pendingCount' => $canApprove ? $this->entries()->where('status', HrmTimeEntry::PENDING)->count() : 0,
            'canCreate' => $this->access->can('devam.create'),
            'employees' => $this->access->can('devam.create') ? $this->scope->query()->where('status', 'active')->orderBy('first_name')->orderBy('last_name')->limit(1500)->get() : collect(),
        ]);
    }

    public function clockIn(Request $request): RedirectResponse
    {
        $own = $this->ownActive();

        if ($this->openEntryFor($own)) {
            throw ValidationException::withMessages(['clock' => 'Zaten girişiniz açık. Önce çıkış yapın.']);
        }

        $now = now();
        $entry = HrmTimeEntry::create([
            'employee_id' => $own->id, 'work_date' => $now->toDateString(), 'clock_in' => $now, 'source' => 'web',
            'status' => HrmTimeEntry::APPROVED, 'created_by_user_id' => $request->user('web')->id,
        ]);
        $this->logEntry($entry, 'created', 'Web girişi '.$now->format('d.m.Y H:i'), null);

        return back()->with('status', 'Giriş kaydedildi: '.$now->format('H:i'));
    }

    public function clockOut(Request $request): RedirectResponse
    {
        $own = $this->ownActive();
        $entry = $this->openEntryFor($own);

        if (! $entry) {
            throw ValidationException::withMessages(['clock' => 'Açık bir girişiniz yok.']);
        }

        $now = now();
        $entry->update(['clock_out' => $now]);
        $this->logEntry($entry, 'edited', 'Web çıkışı '.$now->format('d.m.Y H:i'), null);

        return back()->with('status', 'Çıkış kaydedildi: '.$now->format('H:i'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request, 'devam.create');

        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'clock_in' => ['required', 'date'],
            'clock_out' => ['nullable', 'date'],
            'note' => ['required', 'string', 'max:255'],
        ], ['employee_id.required' => 'Personel seçin.', 'clock_in.required' => 'Giriş saati gerekli.', 'note.required' => 'Elle kayıt için gerekçe yazın.']);

        $employee = $this->scope->query()->find((int) $data['employee_id']);
        if (! $employee) {
            throw ValidationException::withMessages(['employee_id' => 'Bu personel için kayıt giremezsiniz.']);
        }

        [$in, $out] = $this->times($data['clock_in'], $data['clock_out'] ?? null);
        $this->assertNoOverlap($employee->id, $in, $out, null);

        $status = $this->statusFor($employee->id);
        $entry = HrmTimeEntry::create([
            'employee_id' => $employee->id, 'work_date' => $in->toDateString(), 'clock_in' => $in, 'clock_out' => $out, 'source' => 'manual',
            'status' => $status, 'note' => $data['note'], 'created_by_user_id' => $request->user('web')->id,
            'decided_by_user_id' => $status === HrmTimeEntry::APPROVED ? $request->user('web')->id : null, 'decided_at' => $status === HrmTimeEntry::APPROVED ? now() : null,
        ]);
        $this->logEntry($entry, 'created', 'Elle kayıt: '.$this->span($in, $out), $data['note']);
        $this->audit->tenant('hrm.leave_changed', "{$employee->fullName()} için elle devam kaydı girildi ({$in->format('d.m.Y')}).", $entry, ['tur' => 'devam', 'durum' => $status]);

        return redirect()->route('hrm.devam.index')->with('status', $status === HrmTimeEntry::PENDING ? 'Kayıt yönetici onayına gönderildi.' : 'Kayıt eklendi.');
    }

    public function edit(Request $request, int $id): View
    {
        $this->allow($request, 'devam.update');
        $entry = $this->find($id)->load('employee', 'logs');

        return view('hrm::devam.edit', ['entry' => $entry]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'devam.update');
        $entry = $this->find($id)->load('employee');

        if ($entry->status === HrmTimeEntry::REJECTED) {
            throw ValidationException::withMessages(['entry' => 'Reddedilmiş kayıt düzenlenemez.']);
        }

        $data = $request->validate([
            'clock_in' => ['required', 'date'], 'clock_out' => ['nullable', 'date'], 'reason' => ['required', 'string', 'max:255'],
        ], ['clock_in.required' => 'Giriş saati gerekli.', 'reason.required' => 'Düzeltme gerekçesi yazın.']);

        [$in, $out] = $this->times($data['clock_in'], $data['clock_out'] ?? null);
        $this->assertNoOverlap($entry->employee_id, $in, $out, $entry->id);

        $before = $this->span($entry->clock_in, $entry->clock_out);
        $status = $this->statusFor($entry->employee_id);

        DB::transaction(function () use ($entry, $in, $out, $status, $before, $data, $request) {
            $entry->update([
                'work_date' => $in->toDateString(), 'clock_in' => $in, 'clock_out' => $out, 'status' => $status,
                'decided_by_user_id' => $status === HrmTimeEntry::APPROVED ? $request->user('web')->id : null, 'decided_at' => $status === HrmTimeEntry::APPROVED ? now() : null,
            ]);
            $this->logEntry($entry, 'edited', "{$before} → ".$this->span($in, $out), $data['reason']);
        });
        $this->audit->tenant('hrm.leave_changed', "{$entry->employee->fullName()} devam kaydı düzeltildi ({$in->format('d.m.Y')}).", $entry, ['tur' => 'devam', 'durum' => $status]);

        return redirect()->route('hrm.devam.index')->with('status', $status === HrmTimeEntry::PENDING ? 'Düzeltme yönetici onayına gönderildi.' : 'Kayıt düzeltildi.');
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        return $this->decide($request, $id, HrmTimeEntry::APPROVED);
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        return $this->decide($request, $id, HrmTimeEntry::REJECTED);
    }

    private function decide(Request $request, int $id, string $to): RedirectResponse
    {
        $this->allow($request, 'devam.approve');
        $entry = $this->find($id)->load('employee');

        if ($entry->status !== HrmTimeEntry::PENDING) {
            throw ValidationException::withMessages(['entry' => 'Bu kayıt onay beklemiyor.']);
        }
        if ($entry->employee_id === $this->scope->own()?->id && ! $this->access->isAdmin()) {
            throw ValidationException::withMessages(['entry' => 'Kendi kaydınızı yalnızca yönetici onaylayabilir.']);
        }

        $note = $request->validate(['reason' => $to === HrmTimeEntry::REJECTED ? ['required', 'string', 'max:255'] : ['nullable', 'string', 'max:255']], ['reason.required' => 'Ret gerekçesi yazın.'])['reason'] ?? null;

        $entry->update(['status' => $to, 'decided_by_user_id' => $request->user('web')->id, 'decided_at' => now()]);
        $this->logEntry($entry, $to === HrmTimeEntry::APPROVED ? 'approved' : 'rejected', $this->span($entry->clock_in, $entry->clock_out), $note);
        $this->audit->tenant('hrm.leave_changed', "{$entry->employee->fullName()} devam kaydı ".($to === HrmTimeEntry::APPROVED ? 'onaylandı' : 'reddedildi').'.', $entry, ['tur' => 'devam', 'durum' => $to]);

        return back()->with('status', $to === HrmTimeEntry::APPROVED ? 'Kayıt onaylandı.' : 'Kayıt reddedildi.');
    }

    // ── Yardımcılar ────────────────────────────────────────────────────────

    private function entries(): Builder
    {
        return HrmTimeEntry::query()->whereIn('employee_id', $this->scope->query()->select('id'));
    }

    private function find(int $id): HrmTimeEntry
    {
        return $this->entries()->findOrFail($id);
    }

    private function ownActive(): HrmEmployee
    {
        $own = $this->scope->own();

        if (! $own) {
            throw ValidationException::withMessages(['clock' => 'Hesabınız bir personel kaydına bağlı değil.']);
        }
        if (! $own->isActive()) {
            throw ValidationException::withMessages(['clock' => 'Ayrılmış personel için giriş/çıkış yapılamaz.']);
        }

        return $own;
    }

    /** Çıkışı girilmemiş ve unutulmuş sayılmayan giriş. */
    private function openEntryFor(HrmEmployee $e): ?HrmTimeEntry
    {
        return HrmTimeEntry::where('employee_id', $e->id)->where('status', '!=', HrmTimeEntry::REJECTED)->whereNull('clock_out')
            ->where('clock_in', '>=', now()->subHours(self::STALE_HOURS))->orderByDesc('clock_in')->first();
    }

    /** Onay yetkisi olan ve kendi kaydı olmayan (ya da admin) için doğrudan onaylı; diğerleri onaya düşer. */
    private function statusFor(int $employeeId): string
    {
        $canApprove = $this->access->can('devam.approve') && ($employeeId !== $this->scope->own()?->id || $this->access->isAdmin());

        return $canApprove ? HrmTimeEntry::APPROVED : HrmTimeEntry::PENDING;
    }

    /** @return array{0: Carbon, 1: ?Carbon} */
    private function times(string $in, ?string $out): array
    {
        $inC = Carbon::parse($in)->startOfMinute();
        $outC = $out ? Carbon::parse($out)->startOfMinute() : null;

        if ($inC->isFuture()) {
            throw ValidationException::withMessages(['clock_in' => 'Giriş saati gelecekte olamaz.']);
        }
        if ($outC) {
            if ($outC->lte($inC)) {
                throw ValidationException::withMessages(['clock_out' => 'Çıkış saati girişten sonra olmalı.']);
            }
            if ($outC->isFuture()) {
                throw ValidationException::withMessages(['clock_out' => 'Çıkış saati gelecekte olamaz.']);
            }
            if ($inC->diffInHours($outC) > 24) {
                throw ValidationException::withMessages(['clock_out' => 'Bir kayıt 24 saatten uzun olamaz.']);
            }
        }

        return [$inC, $outC];
    }

    private function assertNoOverlap(int $employeeId, Carbon $in, ?Carbon $out, ?int $ignoreId): void
    {
        $farOut = $out ?? now()->addDay();

        $clash = HrmTimeEntry::where('employee_id', $employeeId)->where('status', '!=', HrmTimeEntry::REJECTED)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('clock_in', '<', $farOut)
            ->where(function ($q) use ($in) {
                $q->where('clock_out', '>', $in)
                    ->orWhere(fn ($o) => $o->whereNull('clock_out')->where('clock_in', '>=', now()->subHours(self::STALE_HOURS)));
            })->exists();

        if ($clash) {
            throw ValidationException::withMessages(['clock_in' => 'Bu personelin seçilen saatlerle çakışan başka bir devam kaydı var.']);
        }
    }

    private function span(Carbon $in, ?Carbon $out): string
    {
        return $in->format('d.m.Y H:i').' – '.($out ? $out->format('d.m.Y H:i') : 'çıkış yok');
    }

    private function logEntry(HrmTimeEntry $entry, string $action, ?string $detail, ?string $reason): void
    {
        HrmTimeEntryLog::create(['entry_id' => $entry->id, 'user_id' => auth('web')->id(), 'action' => $action, 'detail' => $detail, 'reason' => $reason]);
    }

    private function date(string $value, Carbon $fallback): Carbon
    {
        try {
            return $value !== '' ? Carbon::parse($value)->startOfDay() : $fallback->copy();
        } catch (\Throwable) {
            return $fallback->copy();
        }
    }
}
