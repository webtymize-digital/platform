<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmPosition;
use Modules\Hrm\Support\Csv;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Modül 15: veri dışa aktarma merkezi (CSV). Kapsam ve alan yetkileri geçerlidir; kimlik no ve ücret hiç aktarılmaz. */
class DataExportController
{
    use AuthorizesHrm;

    private const STATUS = ['pending' => 'Beklemede', 'approved' => 'Onaylandı', 'rejected' => 'Reddedildi', 'cancelled' => 'İptal'];

    public function __construct(private HrmAccess $access, private HrmSettings $settings, private EmployeeAccess $scope, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->gate($request);

        return view('hrm::entegrasyon.export', ['sets' => $this->available(), 'year' => now()->year]);
    }

    public function download(Request $request, string $tur): StreamedResponse
    {
        $this->gate($request);
        abort_unless(isset($this->available()[$tur]), 404);

        $rows = match ($tur) {
            'personel' => $this->personel((string) $request->query('durum', 'hepsi')),
            'izin' => $this->izin((int) $request->query('yil', now()->year)),
            'departman' => $this->departman(),
            default => $this->pozisyon(),
        };

        $this->audit->tenant('hrm.employee_changed', 'Veri dışa aktarıldı: '.$this->available()[$tur].'.', null, ['tur' => 'veri_disa_aktarma', 'veri' => $tur]);

        return Csv::download("{$tur}-listesi.csv", $rows);
    }

    /** @return array<string,string> */
    private function available(): array
    {
        $sets = [];
        if ($this->access->can('personel.view')) {
            $sets['personel'] = 'Personel listesi';
        }
        if ($this->access->can('izin.view')) {
            $sets['izin'] = 'İzin kayıtları';
        }
        if ($this->access->can('organizasyon.view')) {
            $sets['departman'] = 'Departman listesi';
            $sets['pozisyon'] = 'Pozisyon listesi';
        }

        return $sets;
    }

    private function personel(string $status): \Generator
    {
        $contact = $this->access->can('alan.iletisim');
        $header = ['Personel numarası', 'Ad', 'Soyad', 'Durum', 'Departman', 'Pozisyon', 'Unvan', 'Şube', 'Çalışma türü', 'İşe giriş tarihi', 'Ayrılış tarihi'];
        if ($contact) {
            $header = array_merge($header, ['E-posta', 'Telefon']);
        }
        yield $header;

        $q = $this->scope->query()->with(['department:id,name', 'position:id,name', 'jobTitle:id,name', 'branch:id,name'])->orderBy('employee_number');
        if ($status === 'aktif') {
            $q->where('status', HrmEmployee::STATUS_ACTIVE);
        } elseif ($status === 'ayrildi') {
            $q->where('status', HrmEmployee::STATUS_LEFT);
        }

        foreach ($q->cursor() as $e) {
            $row = [
                $e->employee_number, $e->first_name, $e->last_name, $e->status === HrmEmployee::STATUS_ACTIVE ? 'Aktif' : 'Ayrıldı',
                $e->department?->name, $e->position?->name, $e->jobTitle?->name, $e->branch?->name,
                HrmEmployee::EMPLOYMENT_TYPES[$e->employment_type] ?? '', $e->hire_date?->format('d.m.Y'), $e->left_at?->format('d.m.Y'),
            ];
            if ($contact) {
                $row = array_merge($row, [$e->email, $e->phone]);
            }
            yield $row;
        }
    }

    private function izin(int $year): \Generator
    {
        yield ['Personel numarası', 'Ad Soyad', 'İzin türü', 'Başlangıç', 'Bitiş', 'Gün', 'Durum'];

        $ids = $this->scope->query()->pluck('id');
        $year = $year >= 2000 && $year <= 2100 ? $year : now()->year;

        $leaves = HrmLeaveRequest::with(['employee:id,employee_number,first_name,last_name', 'type:id,name'])->whereIn('employee_id', $ids)
            ->whereYear('start_date', $year)->orderBy('start_date')->cursor();

        foreach ($leaves as $l) {
            yield [$l->employee?->employee_number, $l->employee?->fullName(), $l->type?->name, $l->start_date->format('d.m.Y'), $l->end_date->format('d.m.Y'),
                rtrim(rtrim(number_format((float) $l->days, 1, ',', ''), '0'), ','), self::STATUS[$l->status] ?? $l->status];
        }
    }

    private function departman(): \Generator
    {
        yield ['Departman', 'Üst departman', 'Aktif', 'Aktif personel sayısı'];

        $names = HrmDepartment::pluck('name', 'id');
        $counts = HrmEmployee::where('status', HrmEmployee::STATUS_ACTIVE)->selectRaw('department_id, count(*) as c')->groupBy('department_id')->pluck('c', 'department_id');

        foreach (HrmDepartment::orderBy('name')->get() as $d) {
            yield [$d->name, $d->parent_id ? ($names[$d->parent_id] ?? '') : '', $d->is_active ? 'Evet' : 'Hayır', (int) ($counts[$d->id] ?? 0)];
        }
    }

    private function pozisyon(): \Generator
    {
        yield ['Pozisyon', 'Aktif', 'Aktif personel sayısı'];

        $counts = HrmEmployee::where('status', HrmEmployee::STATUS_ACTIVE)->selectRaw('position_id, count(*) as c')->groupBy('position_id')->pluck('c', 'position_id');

        foreach (HrmPosition::orderBy('name')->get() as $p) {
            yield [$p->name, $p->is_active ? 'Evet' : 'Hayır', (int) ($counts[$p->id] ?? 0)];
        }
    }

    private function gate(Request $request): void
    {
        $this->allow($request, 'entegrasyon.export');
        abort_unless($this->settings->featureEnabled('entegrasyon', 'disa_aktar'), 404);
    }
}
