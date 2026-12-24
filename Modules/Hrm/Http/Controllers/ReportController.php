<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Memberships\Models\Membership;
use App\Core\Permissions\Models\ProductAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Models\HrmPosition;
use Modules\Hrm\Models\HrmSavedReport;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Support\LeaveCalculator;
use Modules\Hrm\Support\ReportEngine;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modül 12: standart raporlar, özel rapor oluşturucu, kayıtlı raporlar ve otomatik gönderim. Rota: /ik/rapor
 *
 *  - Tüm hesaplar ReportEngine'de; her rapor görüntüleyenin kendi yetkisi ve personel kapsamıyla çalışır.
 *  - CSV (Excel'de açılır): rapor.export + ilgili modül görüntüleme yetkisi; her dışa aktarma denetim kaydı bırakır, hücreler formül enjeksiyonuna karşı korunur.
 *  - PDF: sayfadaki "Yazdır" ile tarayıcıdan PDF olarak kaydedilir.
 *  - Kayıtlı rapor veri saklamaz, yalnızca tanım. Otomatik gönderim bağlantılı bildirimdir; içinde veri yoktur.
 */
class ReportController
{
    use AuthorizesHrm;

    /** Standart rapor alanları: [başlık, ölçü, gruplama] */
    public const AREAS = [
        'personel' => [['Toplam personel', 'headcount', 'none'], ['Aktif personel', 'active', 'none'], ['İşten ayrılan', 'left', 'none'], ['Yeni işe başlayan', 'hired', 'none'],
            ['Departman dağılımı (aktif)', 'active', 'department'], ['Pozisyon dağılımı (aktif)', 'active', 'position'], ['Çalışma türü dağılımı (aktif)', 'active', 'employment_type']],
        'izin' => [['Kullanılan izin', 'days', 'none'], ['İzin talebi sayısı', 'count', 'none'], ['İzin türü dağılımı', 'days', 'leave_type'],
            ['Departman bazlı izin', 'days', 'department'], ['Personel bazlı izin', 'days', 'employee'], ['Aylara göre izin', 'days', 'month']],
        'devam' => [['Aylara göre çalışma süresi', 'worked_hours', 'month'], ['Geç kalma – personel', 'late_minutes', 'employee'], ['Fazla mesai – departman', 'overtime_hours', 'department'],
            ['Devamsızlık – departman', 'absent_days', 'department'], ['Devamsızlık – personel', 'absent_days', 'employee']],
        'ise_alim' => [['Başvuru sayısı', 'applications', 'none'], ['İşe alınan adaylar', 'hired', 'none'], ['Ortalama işe alım süresi', 'avg_days', 'none'],
            ['Pozisyon bazlı başvurular', 'applications', 'posting'], ['İşe alınanlar – pozisyon', 'hired', 'posting'], ['Başvuru kaynakları', 'applications', 'source']],
        'performans' => [['Hedef gerçekleşme oranı', 'goal_rate', 'none'], ['Departman bazlı hedef gerçekleşme', 'goal_rate', 'department'], ['Hedefler – durum', 'goals', 'status'],
            ['Departman bazlı değerlendirme puanı', 'review_score', 'department']],
        'egitim' => [['Atanan katılım', 'assigned', 'none'], ['Tamamlayan', 'completed', 'none'], ['Tamamlanan eğitim süresi', 'hours', 'none'],
            ['Kategori bazlı tamamlama', 'completed', 'category'], ['Departman bazlı eğitim süresi', 'hours', 'department'], ['Eğitim bazlı tamamlama', 'completed', 'training']],
    ];

    public function __construct(private HrmAccess $access, private HrmSettings $settings, private AuditLogger $audit, private ReportEngine $engine) {}

    // ── Standart raporlar ──

    public function index(Request $request): View
    {
        $this->allow($request, 'rapor.view');
        [$from, $to] = $this->range($request);
        [$dept, $pos] = $this->filters($request);
        $sources = $this->engine->sources();
        $area = array_key_exists((string) $request->query('alan'), $sources) ? (string) $request->query('alan') : (array_key_first($sources) ?? null);

        $sections = $area ? $this->sections($area, $from, $to, $dept, $pos) : [];

        return view('hrm::rapor.index', [
            'sources' => $sources, 'area' => $area, 'sections' => $sections, 'from' => $from, 'to' => $to, 'dept' => $dept, 'pos' => $pos,
            'departments' => HrmDepartment::where('is_active', true)->orderBy('name')->get(['id', 'name']), 'positions' => HrmPosition::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'remaining' => $area === 'izin' ? $this->remainingLeaves($dept, $pos, $to->year) : null,
            'canExport' => $this->access->can('rapor.export'), 'custom' => $this->settings->featureEnabled('rapor', 'ozel_rapor'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->allow($request, 'rapor.export');
        [$from, $to] = $this->range($request);
        [$dept, $pos] = $this->filters($request);
        $area = (string) $request->query('alan');
        abort_unless(array_key_exists($area, $this->engine->sources()), 404);

        $sections = $this->sections($area, $from, $to, $dept, $pos);
        $this->audit->tenant('hrm.employee_changed', 'Rapor dışa aktarıldı: '.ReportEngine::SOURCES[$area]['label'].'.', null, ['tur' => 'rapor', 'alan' => $area]);

        return $this->csv("rapor-{$area}.csv", $sections);
    }

    // ── Özel rapor oluşturucu ──

    public function custom(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'rapor.view');
        $builder = $this->access->can('rapor.create');

        $config = null;
        $errors = [];
        $result = null;
        if ($builder && $request->query('kaynak')) {
            [$config, $errors] = $this->configFromRequest($request->query());
            $result = $config ? $this->engine->run($config['source'], $config['group'], $config['measure'], $config['from'], $config['to'], $config['dept'], $config['pos']) : null;
        }

        return view('hrm::rapor.custom', $this->customViewData() + ['config' => $config, 'result' => $result, 'problems' => $errors, 'saved' => null, 'builder' => $builder]);
    }

    public function customExport(Request $request): StreamedResponse
    {
        $this->gate();
        $this->allow($request, 'rapor.export');
        [$config, $errors] = $this->configFromRequest($request->query());
        abort_unless($config, 404);

        return $this->exportConfig($config, 'ozel-rapor.csv', 'Özel rapor dışa aktarıldı.');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'rapor.create');

        $name = trim((string) $request->validate(['name' => ['required', 'string', 'max:120']], ['name.required' => 'Rapor adı gerekli.'])['name']);
        [$config, $errors] = $this->configFromRequest($request->all());
        if (! $config) {
            return back()->withErrors($errors)->withInput();
        }

        $report = HrmSavedReport::create([
            'name' => $name, 'source' => $config['source'], 'group_by' => $config['group'], 'measure' => $config['measure'], 'range_key' => $config['range_key'],
            'date_from' => $config['range_key'] === 'custom' ? $config['from']->toDateString() : null, 'date_to' => $config['range_key'] === 'custom' ? $config['to']->toDateString() : null,
            'department_id' => $config['dept'], 'position_id' => $config['pos'], 'created_by_user_id' => $request->user('web')->id,
        ]);
        $this->audit->tenant('hrm.employee_changed', "“{$report->name}” raporu kaydedildi.", $report, ['tur' => 'kayitli_rapor']);

        return redirect()->route('hrm.rapor.saved', ['id' => $report->id])->with('status', 'Rapor kaydedildi.');
    }

    public function saved(Request $request, int $id): View
    {
        $this->gate();
        $this->allow($request, 'rapor.view');
        $report = HrmSavedReport::findOrFail($id);
        $config = $this->configFromSaved($report);
        abort_unless($this->engine->allowed($config['source'], $config['group'], $config['measure']), 403);

        return view('hrm::rapor.custom', $this->customViewData() + [
            'config' => $config, 'result' => $this->engine->run($config['source'], $config['group'], $config['measure'], $config['from'], $config['to'], $config['dept'], $config['pos']),
            'problems' => [], 'saved' => $report, 'builder' => $this->access->can('rapor.create'),
            'canManageSaved' => $this->access->can('rapor.create') && $this->ownsOrAdmin($report, $request),
            'recipients' => $this->recipientOptions(), 'scheduleOn' => $this->settings->featureEnabled('rapor', 'otomatik_gonderim'),
        ]);
    }

    public function savedExport(Request $request, int $id): StreamedResponse
    {
        $this->gate();
        $this->allow($request, 'rapor.export');
        $report = HrmSavedReport::findOrFail($id);
        $config = $this->configFromSaved($report);
        abort_unless($this->engine->allowed($config['source'], $config['group'], $config['measure']), 403);

        return $this->exportConfig($config, 'rapor-'.$report->id.'.csv', "“{$report->name}” raporu dışa aktarıldı.");
    }

    public function schedule(Request $request, int $id): RedirectResponse
    {
        abort_unless($this->settings->featureEnabled('rapor', 'otomatik_gonderim'), 404);
        $this->gate();
        $this->allow($request, 'rapor.create');
        $report = HrmSavedReport::findOrFail($id);
        abort_unless($this->ownsOrAdmin($report, $request), 403);

        $data = $request->validate(['schedule' => ['required', Rule::in(array_keys(HrmSavedReport::SCHEDULES))], 'recipients' => ['nullable', 'array', 'max:100'], 'recipients.*' => ['integer']],
            ['schedule.required' => 'Gönderim sıklığını seçin.']);

        $valid = $this->recipientOptions()->pluck('user_id')->all();
        $recipients = array_values(array_intersect(array_map('intval', $data['recipients'] ?? []), $valid));
        if ($data['schedule'] !== 'none' && $recipients === []) {
            return back()->withErrors(['recipients' => 'Otomatik gönderim için en az bir alıcı seçin.']);
        }

        $report->update(['schedule' => $data['schedule'], 'recipient_user_ids' => $recipients]);
        $this->audit->tenant('hrm.employee_changed', "“{$report->name}” raporunun otomatik gönderimi güncellendi.", $report, ['tur' => 'kayitli_rapor']);

        return back()->with('status', 'Gönderim ayarı kaydedildi.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'rapor.create');
        $report = HrmSavedReport::findOrFail($id);
        abort_unless($this->ownsOrAdmin($report, $request), 403);

        $name = $report->name;
        $report->delete();
        $this->audit->tenant('hrm.employee_changed', "“{$name}” kayıtlı raporu silindi.", null, ['tur' => 'kayitli_rapor']);

        return redirect()->route('hrm.rapor.custom')->with('status', 'Rapor silindi.');
    }

    // ── Yardımcılar ──

    private function sections(string $area, Carbon $from, Carbon $to, ?int $dept, ?int $pos): array
    {
        $out = [];
        foreach (self::AREAS[$area] as [$title, $measure, $group]) {
            if ($this->engine->allowed($area, $group, $measure)) {
                $out[] = ['title' => $title, 'group' => $group, 'result' => $this->engine->run($area, $group, $measure, $from, $to, $dept, $pos)];
            }
        }

        return $out;
    }

    /** Standart raporda aralık: baslangic/bitis; yoksa yılbaşından bugüne. En çok 5 yıl. */
    private function range(Request $request): array
    {
        $to = $this->date((string) $request->query('bitis', ''), today());
        $from = $this->date((string) $request->query('baslangic', ''), today()->startOfYear());
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from->lt($to->copy()->subYears(5)) ? $to->copy()->subYears(5) : $from, $to];
    }

    private function filters(Request $request): array
    {
        $d = (int) $request->query('departman', 0);
        $p = (int) $request->query('pozisyon', 0);

        return [$d > 0 ? $d : null, $p > 0 ? $p : null];
    }

    private function date(string $value, Carbon $fallback): Carbon
    {
        try {
            return $value !== '' ? Carbon::parse($value)->startOfDay() : $fallback->copy();
        } catch (\Throwable) {
            return $fallback->copy();
        }
    }

    /** @return array{0: ?array, 1: array} yapılandırma ya da hata mesajları */
    private function configFromRequest(array $in): array
    {
        $v = Validator::make($in, [
            'kaynak' => ['required', 'string'], 'olcu' => ['required', 'string'], 'grup' => ['nullable', 'string'], 'aralik' => ['nullable', Rule::in(array_keys(HrmSavedReport::RANGES))],
            'baslangic' => ['nullable', 'date'], 'bitis' => ['nullable', 'date'], 'departman' => ['nullable', 'integer'], 'pozisyon' => ['nullable', 'integer'],
        ], ['kaynak.required' => 'Veri kaynağı seçin.', 'olcu.required' => 'Ölçü seçin.', 'baslangic.date' => 'Başlangıç tarihi geçersiz.', 'bitis.date' => 'Bitiş tarihi geçersiz.']);

        if ($v->fails()) {
            return [null, $v->errors()->all()];
        }
        $d = $v->validated();
        $group = ($d['grup'] ?? '') === '' ? 'none' : $d['grup'];
        if (! $this->engine->allowed($d['kaynak'], $group, $d['olcu'])) {
            return [null, ['Bu kaynak, ölçü veya gruplama için yetkiniz yok ya da seçim geçersiz.']];
        }

        $key = $d['aralik'] ?? 'year';
        [$from, $to] = $this->resolveRange($key, $d['baslangic'] ?? null, $d['bitis'] ?? null);

        return [[
            'source' => $d['kaynak'], 'measure' => $d['olcu'], 'group' => $group, 'range_key' => $key, 'from' => $from, 'to' => $to,
            'dept' => ! empty($d['departman']) ? (int) $d['departman'] : null, 'pos' => ! empty($d['pozisyon']) ? (int) $d['pozisyon'] : null,
        ], []];
    }

    private function configFromSaved(HrmSavedReport $r): array
    {
        [$from, $to] = $this->resolveRange($r->range_key, $r->date_from?->toDateString(), $r->date_to?->toDateString());

        return ['source' => $r->source, 'measure' => $r->measure, 'group' => $r->group_by ?? 'none', 'range_key' => $r->range_key, 'from' => $from, 'to' => $to, 'dept' => $r->department_id, 'pos' => $r->position_id];
    }

    private function resolveRange(string $key, ?string $from, ?string $to): array
    {
        return match ($key) {
            '30d' => [today()->subDays(30), today()],
            '90d' => [today()->subDays(90), today()],
            'last_year' => [today()->subYear()->startOfYear(), today()->subYear()->endOfYear()->startOfDay()],
            'custom' => [$this->date((string) $from, today()->startOfYear()), $this->date((string) $to, today())],
            default => [today()->startOfYear(), today()],
        };
    }

    private function exportConfig(array $config, string $filename, string $auditText): StreamedResponse
    {
        $result = $this->engine->run($config['source'], $config['group'], $config['measure'], $config['from'], $config['to'], $config['dept'], $config['pos']);
        $this->audit->tenant('hrm.employee_changed', $auditText, null, ['tur' => 'rapor', 'alan' => $config['source']]);

        return $this->csv($filename, [['title' => ReportEngine::SOURCES[$config['source']]['label'].' – '.$result['label'], 'group' => $config['group'], 'result' => $result]]);
    }

    private function csv(string $filename, array $sections): StreamedResponse
    {
        // Formül enjeksiyonuna karşı ' öneki; yalnızca ayırıcı, tırnak ve satır sonu içeren hücreler tırnaklanır (Excel uyumu).
        $cell = function ($v) {
            $v = (string) $v;
            $v = preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;

            return preg_match('/[;"\r\n]/', $v) ? '"'.str_replace('"', '""', $v).'"' : $v;
        };
        $line = fn (array $cells) => implode(';', array_map($cell, $cells))."\n";

        return response()->streamDownload(function () use ($sections, $line) {
            echo "\xEF\xBB\xBF";
            foreach ($sections as $s) {
                $r = $s['result'];
                echo $line([$s['title'], $r['unit']]);
                if ($s['group'] === 'none') {
                    echo $line(['Toplam', $r['total'] ?? '']);
                } else {
                    foreach ($r['rows'] as $row) {
                        echo $line([$row['label'], $row['value']]);
                    }
                }
                echo "\n";
            }
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function customViewData(): array
    {
        return [
            'sources' => $this->engine->sources(), 'measuresBySource' => collect($this->engine->sources())->map(fn ($d, $k) => $this->engine->measures($k))->all(),
            'savedReports' => HrmSavedReport::orderBy('name')->get(),
            'departments' => HrmDepartment::where('is_active', true)->orderBy('name')->get(['id', 'name']), 'positions' => HrmPosition::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canExport' => $this->access->can('rapor.export'),
        ];
    }

    /** Standart izin raporu: personel bazında kalan izin (süresi sınırlı türler), kapsamdaki aktif personel. */
    private function remainingLeaves(?int $dept, ?int $pos, int $year): ?array
    {
        $types = HrmLeaveType::where('accrual', '!=', 'unlimited')->orderBy('name')->get();
        if ($types->isEmpty()) {
            return null;
        }
        $emps = $this->engine->employees($dept, $pos)->where('status', HrmEmployee::STATUS_ACTIVE)->orderBy('first_name')->orderBy('last_name')->limit(300)->get();
        $summary = LeaveCalculator::summary($emps, $types, $year);

        return ['types' => $types, 'year' => $year, 'rows' => $emps->map(fn ($e) => ['name' => $e->fullName(), 'cells' => $types->map(fn ($t) => $summary[$e->id][$t->id]['remaining'] ?? null)->all()])->all()];
    }

    private function recipientOptions()
    {
        return Membership::with('user:id,name,email')->where('status', Membership::STATUS_ACTIVE)
            ->whereIn('id', ProductAccess::where('product_key', 'hrm')->select('membership_id'))->get()
            ->map(fn ($m) => (object) ['user_id' => $m->user_id, 'name' => $m->user?->name ?? '—'])->sortBy('name')->values();
    }

    private function ownsOrAdmin(HrmSavedReport $report, Request $request): bool
    {
        return $this->access->isAdmin() || $report->created_by_user_id === $request->user('web')->id;
    }

    private function gate(): void
    {
        abort_unless($this->settings->featureEnabled('rapor', 'ozel_rapor'), 404);
    }
}
