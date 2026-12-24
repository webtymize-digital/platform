<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Modules\Hrm\Models\HrmApiKey;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmPosition;
use Modules\Hrm\Support\ApiAccess;
use Modules\Hrm\Support\ApiEmployeeAccess;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Support\ReportEngine;
use Modules\Hrm\Support\Timesheet;

/** Salt-okunur API (v1). Kimlik numarası, ücret, belge ve sağlık verisi hiçbir uç noktada yoktur. */
class ApiV1Controller
{
    public function __construct(private HrmSettings $settings, private CurrentOrganization $current) {}

    public function personel(Request $request): JsonResponse
    {
        $this->need($request, 'personel');
        $contact = $this->key($request)->include_contact;

        $q = HrmEmployee::with(['department:id,name', 'position:id,name', 'jobTitle:id,name', 'branch:id,name'])->orderBy('id');

        match ((string) $request->query('durum')) {
            'aktif' => $q->where('status', HrmEmployee::STATUS_ACTIVE),
            'ayrildi' => $q->where('status', HrmEmployee::STATUS_LEFT),
            default => null,
        };
        if ($request->filled('departman_id')) {
            $q->where('department_id', (int) $request->query('departman_id'));
        }
        if ($since = $this->date($request->query('guncelleme'))) {
            $q->where('updated_at', '>=', $since);
        }

        return $this->page($request, $q, fn (HrmEmployee $e) => $this->employee($e, $contact));
    }

    public function personelDetay(Request $request, int $id): JsonResponse
    {
        $this->need($request, 'personel');
        $e = HrmEmployee::with(['department:id,name', 'position:id,name', 'jobTitle:id,name', 'branch:id,name'])->findOrFail($id);

        return response()->json(['data' => $this->employee($e, $this->key($request)->include_contact)]);
    }

    public function departmanlar(Request $request): JsonResponse
    {
        $this->need($request, 'departman');

        return $this->page($request, HrmDepartment::orderBy('id'), fn (HrmDepartment $d) => [
            'id' => $d->id, 'ad' => $d->name, 'ust_departman_id' => $d->parent_id, 'yonetici_id' => $d->manager_id, 'aktif' => (bool) $d->is_active,
        ]);
    }

    public function pozisyonlar(Request $request): JsonResponse
    {
        $this->need($request, 'pozisyon');

        return $this->page($request, HrmPosition::orderBy('id'), fn (HrmPosition $p) => ['id' => $p->id, 'ad' => $p->name, 'aktif' => (bool) $p->is_active]);
    }

    public function izinler(Request $request): JsonResponse
    {
        $this->need($request, 'izin');
        $this->moduleOpen('izin');

        $year = (int) $request->query('yil', now()->year);
        $q = HrmLeaveRequest::with('type:id,name')->whereYear('start_date', $year >= 2000 && $year <= 2100 ? $year : now()->year)->orderBy('id');

        if (in_array($status = (string) $request->query('durum'), ['pending', 'approved', 'rejected', 'cancelled'], true)) {
            $q->where('status', $status);
        }
        if ($request->filled('personel_id')) {
            $q->where('employee_id', (int) $request->query('personel_id'));
        }

        return $this->page($request, $q, fn (HrmLeaveRequest $l) => [
            'id' => $l->id, 'personel_id' => $l->employee_id, 'izin_turu' => ['id' => $l->leave_type_id, 'ad' => $l->type?->name],
            'baslangic' => $l->start_date->toDateString(), 'bitis' => $l->end_date->toDateString(), 'gun' => (float) $l->days, 'durum' => $l->status,
        ]);
    }

    /** Aylık puantaj özeti (dakika cinsinden), aktif personel için. */
    public function devam(Request $request): JsonResponse
    {
        $this->need($request, 'devam');
        $this->moduleOpen('devam');

        $month = (string) $request->query('ay');
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1, 422, 'ay parametresi YYYY-AA biçiminde olmalı.');

        $paginator = HrmEmployee::where('status', HrmEmployee::STATUS_ACTIVE)->orderBy('id')->paginate($this->per($request, 50, 50), ['*'], 'sayfa');
        $sheets = Timesheet::build($paginator->getCollection(), Carbon::createFromFormat('!Y-m', $month), true);

        $data = $paginator->getCollection()->map(function (HrmEmployee $e) use ($sheets) {
            $t = $sheets[$e->id]['totals'] ?? [];

            return ['personel_id' => $e->id, 'personel_no' => $e->employee_number, 'is_gunu' => $t['workdays'] ?? 0, 'beklenen_dakika' => $t['expected'] ?? 0,
                'calisilan_dakika' => $t['worked'] ?? 0, 'gec_kalma_dakika' => $t['late_minutes'] ?? 0, 'fazla_mesai_dakika' => $t['overtime'] ?? 0,
                'devamsiz_gun' => $t['absent_days'] ?? 0, 'izinli_gun' => $t['leave_days'] ?? 0];
        })->values();

        return $this->envelope($paginator, $data->all());
    }

    /** Rapor kaynakları: GET /rapor  ·  Rapor sonucu: GET /rapor/{kaynak}?olcu=…&grup=…&baslangic=…&bitis=… */
    public function raporlar(Request $request): JsonResponse
    {
        $this->need($request, 'rapor');
        $engine = $this->engine($request);

        $out = [];
        foreach ($engine->sources() as $key => $def) {
            $out[$key] = ['ad' => $def['label'], 'olculer' => array_map(fn ($m) => $m[0], $engine->measures($key)), 'gruplar' => ['none' => 'Toplam'] + $def['groups']];
        }

        return response()->json(['data' => $out]);
    }

    public function rapor(Request $request, string $kaynak): JsonResponse
    {
        $this->need($request, 'rapor');
        $engine = $this->engine($request);

        abort_unless(array_key_exists($kaynak, $engine->sources()), 404, 'Rapor kaynağı bulunamadı.');

        $measure = (string) $request->query('olcu');
        $group = (string) $request->query('grup', 'none');
        abort_unless($engine->allowed($kaynak, $group, $measure) && array_key_exists($measure, $engine->measures($kaynak)), 422, 'Geçersiz ölçü veya gruplama.');

        $from = $this->date($request->query('baslangic')) ?? now()->startOfYear();
        $to = $this->date($request->query('bitis')) ?? now();
        abort_if($to->lt($from) || $from->diffInDays($to) > 800, 422, 'Tarih aralığı geçersiz (en fazla yaklaşık 2 yıl).');

        $dept = $request->filled('departman_id') ? (int) $request->query('departman_id') : null;
        $pos = $request->filled('pozisyon_id') ? (int) $request->query('pozisyon_id') : null;

        $r = $engine->run($kaynak, $group, $measure, $from, $to, $dept, $pos);

        return response()->json(['data' => ['baslik' => $r['label'], 'birim' => $r['unit'], 'toplam' => $r['total'],
            'satirlar' => array_map(fn ($row) => ['etiket' => $row['label'], 'deger' => $row['value']], $r['rows']), 'kisaltildi' => $r['truncated']]]);
    }

    // ── Yardımcılar ──

    private function key(Request $request): HrmApiKey
    {
        return $request->attributes->get('hrm_api_key');
    }

    private function need(Request $request, string $scope): void
    {
        abort_unless($this->key($request)->hasScope($scope), 403, 'Bu anahtarın bu veriye erişim yetkisi yok.');
    }

    private function moduleOpen(string $module): void
    {
        abort_unless($this->settings->moduleEnabled($module), 404, 'Bu modül firmada açık değil.');
    }

    private function engine(Request $request): ReportEngine
    {
        $access = new ApiAccess($this->current, $this->settings, $this->key($request));

        return new ReportEngine(new ApiEmployeeAccess($access, $this->current), $access);
    }

    private function date(mixed $v): ?Carbon
    {
        if (! is_string($v) || $v === '') {
            return null;
        }
        try {
            return Carbon::parse($v);
        } catch (\Throwable) {
            abort(422, 'Tarih biçimi geçersiz (YYYY-AA-GG).');
        }
    }

    private function per(Request $request, int $default = 50, int $max = 100): int
    {
        return max(1, min($max, (int) $request->query('sayfa_boyutu', $default)));
    }

    private function page(Request $request, $query, callable $map): JsonResponse
    {
        $paginator = $query->paginate($this->per($request), ['*'], 'sayfa');

        return $this->envelope($paginator, $paginator->getCollection()->map($map)->values()->all());
    }

    private function envelope(LengthAwarePaginator $p, array $data): JsonResponse
    {
        return response()->json(['data' => $data, 'meta' => ['sayfa' => $p->currentPage(), 'sayfa_boyutu' => $p->perPage(), 'toplam' => $p->total(), 'son_sayfa' => $p->lastPage()]]);
    }

    private function employee(HrmEmployee $e, bool $contact): array
    {
        $row = [
            'id' => $e->id, 'personel_no' => $e->employee_number, 'ad' => $e->first_name, 'soyad' => $e->last_name,
            'durum' => $e->status === HrmEmployee::STATUS_ACTIVE ? 'aktif' : 'ayrildi',
            'departman' => $e->department ? ['id' => $e->department->id, 'ad' => $e->department->name] : null,
            'pozisyon' => $e->position ? ['id' => $e->position->id, 'ad' => $e->position->name] : null,
            'unvan' => $e->jobTitle?->name, 'sube' => $e->branch?->name, 'yonetici_id' => $e->manager_id,
            'calisma_turu' => HrmEmployee::EMPLOYMENT_TYPES[$e->employment_type] ?? null,
            'ise_giris' => $e->hire_date?->toDateString(), 'ayrilis' => $e->left_at?->toDateString(),
        ];

        return $contact ? $row + ['eposta' => $e->email, 'telefon' => $e->phone] : $row;
    }
}
