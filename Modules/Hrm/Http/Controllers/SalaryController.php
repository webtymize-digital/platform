<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmBenefitType;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmEmployeeBenefit;
use Modules\Hrm\Models\HrmSalary;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Support\SalaryLookup;
use Symfony\Component\HttpFoundation\Response;

/**
 * Modül 10: personel ücret bilgileri. Rota: /ik/ucret
 *
 * Güvenlik kuralları (ücret hassas veridir):
 *  - Her sayfa hem modül yetkisi (ucret.*) hem "ücret bilgilerini görme" alan yetkisi ister; ikisi birden yoksa 403.
 *  - Kayıtlar rolün kapsamıyla sınırlıdır; kapsam dışı personel 404.
 *  - Tutarlar veritabanında şifreli durur. İşlem kaydına tutar yalnızca ayrıntı alanında (önceki/yeni değer) yazılır, açıklamada geçmez.
 *  - Değişiklik onayı açıksa kayıt "onay bekliyor" girer; talebi açan kişi kendi talebini onaylayamaz (işletme yöneticisi hariç).
 *  - Ücret kaydı silinmez; yanlış kayıt reddedilir/yenisiyle düzeltilir, geçmiş korunur.
 */
class SalaryController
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
        $this->amounts($request);

        $term = trim((string) $request->query('q', ''));
        $status = in_array($request->query('durum'), ['active', 'left', 'all'], true) ? (string) $request->query('durum') : 'active';

        $query = $this->scope->query()->with('department')->whereNull('archived_at')->orderBy('first_name')->orderBy('last_name');
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if ($term !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $query->where(fn ($q) => $q->where('first_name', $like, $pattern)->orWhere('last_name', $like, $pattern)->orWhere('employee_number', $like, $pattern)
                ->orWhereRaw("(first_name || ' ' || last_name) {$like} ?", [$pattern]));
        }

        $employees = $query->paginate(25)->withQueryString();

        return view('hrm::ucret.index', [
            'employees' => $employees,
            'current' => SalaryLookup::current(collect($employees->items())->pluck('id')->all()),
            'q' => $term,
            'status' => $status,
            'approvalOn' => $this->approvalOn(),
            'pendingCount' => $this->approvalOn() && $this->access->can('ucret.approve') ? $this->salaries()->where('status', HrmSalary::PENDING)->count() : 0,
            'canExport' => $this->access->can('ucret.export'),
        ]);
    }

    public function show(Request $request, int $employee): View
    {
        $this->amounts($request);
        $e = $this->scope->find($employee);
        $benefitsOn = $this->settings->featureEnabled('ucret', 'yan_haklar');

        return view('hrm::ucret.show', [
            'employee' => $e,
            'history' => HrmSalary::where('employee_id', $e->id)->orderByDesc('effective_date')->orderByDesc('id')->get(),
            'current' => SalaryLookup::current([$e->id])->get($e->id),
            'approvalOn' => $this->approvalOn(),
            'benefitsOn' => $benefitsOn,
            'benefits' => $benefitsOn ? HrmEmployeeBenefit::with('type')->where('employee_id', $e->id)->orderByDesc('starts_on')->get() : collect(),
            'benefitTypes' => $benefitsOn ? HrmBenefitType::where('is_active', true)->orderBy('name')->get() : collect(),
            'canCreate' => $this->access->can('ucret.create'),
            'canUpdate' => $this->access->can('ucret.update'),
            'canDelete' => $this->access->can('ucret.delete'),
        ]);
    }

    public function store(Request $request, int $employee): RedirectResponse
    {
        $this->amounts($request);
        $this->allow($request, 'ucret.create');
        $e = $this->scope->find($employee);

        $data = $request->validate([
            'effective_date' => ['required', 'date'],
            'gross' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'net' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'period' => ['required', 'in:aylik,gunluk,saatlik'],
            'currency' => ['required', 'in:TRY,USD,EUR'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['effective_date.required' => 'Yürürlük tarihi gerekli.', 'gross.required' => 'Brüt ücret gerekli.', 'gross.numeric' => 'Brüt ücret sayı olmalı.', 'net.numeric' => 'Net ücret sayı olmalı.']);

        if (($data['net'] ?? '') !== '' && (float) $data['net'] > (float) $data['gross']) {
            throw ValidationException::withMessages(['net' => 'Net ücret brüt ücretten büyük olamaz.']);
        }

        $previous = SalaryLookup::current([$e->id])->get($e->id);
        $status = $this->approvalOn() ? HrmSalary::PENDING : HrmSalary::APPROVED;

        $salary = HrmSalary::create([
            'employee_id' => $e->id, 'effective_date' => $data['effective_date'],
            'gross' => SalaryLookup::normalize($data['gross']), 'net' => ($data['net'] ?? '') === '' ? null : SalaryLookup::normalize($data['net']),
            'currency' => $data['currency'], 'period' => $data['period'], 'reason' => $data['reason'] ?? null,
            'status' => $status, 'requested_by_user_id' => $request->user('web')->id,
        ]);

        $this->log("{$e->fullName()} için ücret kaydı eklendi (yürürlük {$salary->effective_date->format('d.m.Y')}, ".($status === HrmSalary::PENDING ? 'onay bekliyor' : 'onaylı').').', $salary, [
            'onceki_brut' => $previous?->grossValue(), 'yeni_brut' => $salary->grossValue(), 'yeni_net' => $salary->netValue(), 'durum' => $status,
        ]);

        return redirect()->route('hrm.ucret.show', ['employee' => $e->id])->with('status', $status === HrmSalary::PENDING ? 'Ücret değişikliği onaya gönderildi.' : 'Ücret kaydı eklendi.');
    }

    public function approvals(Request $request): View
    {
        $this->amounts($request);
        abort_unless($this->approvalOn(), 404);
        $this->allow($request, 'ucret.approve');

        $rows = $this->salaries()->with('employee')->where('status', HrmSalary::PENDING)->orderBy('effective_date')->orderBy('id')->get();

        return view('hrm::ucret.approvals', [
            'rows' => $rows,
            'current' => SalaryLookup::current($rows->pluck('employee_id')->unique()->all()),
            'ownEmployeeId' => $this->scope->own()?->id,
            'isAdmin' => $this->access->isAdmin(),
            'userId' => $request->user('web')->id,
        ]);
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        return $this->decide($request, $id, true);
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        return $this->decide($request, $id, false);
    }

    public function export(Request $request): Response
    {
        $this->amounts($request);
        $this->allow($request, 'ucret.export');

        $employees = $this->scope->query()->with('department')->where('status', HrmEmployee::STATUS_ACTIVE)->whereNull('archived_at')->orderBy('first_name')->orderBy('last_name')->get();
        $current = SalaryLookup::current($employees->pluck('id')->all());

        $this->audit->tenant('hrm.salary_exported', "Ücret listesi dışa aktarıldı ({$employees->count()} personel).", null, ['tur' => 'ücret']);

        return response()->streamDownload(function () use ($employees, $current) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Personel no', 'Ad soyad', 'Departman', 'Brüt', 'Net', 'Para birimi', 'Dönem', 'Yürürlük tarihi'], ';', '"', '\\');
            foreach ($employees as $e) {
                $s = $current->get($e->id);
                fputcsv($out, array_map($this->csvSafe(...), [
                    $e->employee_number, $e->fullName(), $e->department?->name ?? '',
                    $s ? number_format($s->grossValue(), 2, ',', '') : '', $s && $s->netValue() !== null ? number_format($s->netValue(), 2, ',', '') : '',
                    $s?->currency ?? '', $s ? HrmSalary::PERIODS[$s->period] : '', $s?->effective_date->format('d.m.Y') ?? '',
                ]), ';', '"', '\\');
            }
            fclose($out);
        }, 'ucret-listesi-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ── Yardımcılar ──

    private function decide(Request $request, int $id, bool $approve): RedirectResponse
    {
        $this->amounts($request);
        abort_unless($this->approvalOn(), 404);
        $this->allow($request, 'ucret.approve');

        $salary = $this->salaries()->with('employee')->findOrFail($id);

        if ($salary->status !== HrmSalary::PENDING) {
            throw ValidationException::withMessages(['salary' => 'Bu kayıt zaten sonuçlandırılmış.']);
        }

        $user = $request->user('web');
        if ($salary->requested_by_user_id === $user->id && ! $this->access->isAdmin()) {
            throw ValidationException::withMessages(['salary' => 'Kendi açtığınız ücret değişikliğini onaylayamaz ya da reddedemezsiniz.']);
        }
        if ($this->scope->own()?->id === $salary->employee_id && ! $this->access->isAdmin()) {
            throw ValidationException::withMessages(['salary' => 'Kendi ücretiniz için karar veremezsiniz.']);
        }

        $note = $approve
            ? ($request->validate(['decision_note' => ['nullable', 'string', 'max:500']])['decision_note'] ?? null)
            : $request->validate(['decision_note' => ['required', 'string', 'max:500']], ['decision_note.required' => 'Reddetme gerekçesini yazın.'])['decision_note'];

        $salary->update(['status' => $approve ? HrmSalary::APPROVED : HrmSalary::REJECTED, 'decided_by_user_id' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);

        $this->log("{$salary->employee->fullName()} için ücret değişikliği ".($approve ? 'onaylandı' : 'reddedildi').' (yürürlük '.$salary->effective_date->format('d.m.Y').').', $salary, [
            'brut' => $salary->grossValue(), 'durum' => $salary->status,
        ]);

        return back()->with('status', $approve ? 'Ücret değişikliği onaylandı.' : 'Ücret değişikliği reddedildi.');
    }

    private function salaries()
    {
        return HrmSalary::query()->whereIn('employee_id', $this->scope->query()->select('id'));
    }

    /** Ücret ekranları için "ücret bilgilerini görme" alan yetkisi şart. */
    private function amounts(Request $request): void
    {
        $this->allow($request, 'alan.ucret');
    }

    private function approvalOn(): bool
    {
        return $this->settings->featureEnabled('ucret', 'degisiklik_onayi');
    }

    private function log(string $description, ?HrmSalary $subject, array $details): void
    {
        $this->audit->tenant('hrm.salary_changed', $description, $subject, ['tur' => 'ücret'] + $details);
    }

    private function csvSafe(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
