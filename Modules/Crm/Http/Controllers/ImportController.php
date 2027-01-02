<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Crm\Models\Pipeline;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\CrmDefaults;
use Modules\Crm\Support\Importer;
use Modules\Crm\Support\Spreadsheet;
use Symfony\Component\HttpFoundation\Response;

/**
 * CSV / Excel içe aktarma sihirbazı: dosya yükle → sütunları eşleştir → sonucu ve hatalı satırları gör.
 * Yalnızca yazma yetkisi olanlar kullanır; kayıtlar içe aktaran kullanıcının yetkisiyle oluşturulur.
 */
class ImportController
{
    public function __construct(private CrmAccess $access, private AuditLogger $audit, private CurrentOrganization $current, private Importer $importer) {}

    public function index(Request $request): View
    {
        $this->allow();

        return view('crm::import.index', [
            'entities' => Importer::ENTITIES, 'tur' => $this->entity($request->query('tur')) ?? 'companies',
            'excel' => Spreadsheet::zipAvailable(), 'requires' => collect(Importer::ENTITIES)->map(fn ($l, $k) => $this->importer->requiredLabel($k))->all(),
        ]);
    }

    public function template(Request $request, string $entity)
    {
        $this->allow();
        abort_unless(isset(Importer::ENTITIES[$entity]), 404);
        [$header, $sample] = $this->importer->template($entity);

        return response(Spreadsheet::csv($header, [$sample]), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="crm-'.$entity.'-sablon.csv"',
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $this->allow();
        $data = $request->validate([
            'tur' => ['required', 'in:'.implode(',', array_keys(Importer::ENTITIES))],
            'dosya' => ['required', 'file', 'max:5120'],
        ], ['dosya.required' => 'Bir dosya seçin.', 'dosya.max' => 'Dosya en fazla 5 MB olabilir.']);

        $file = $request->file('dosya');
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['csv', 'txt', 'xlsx'], true)) {
            return back()->withInput()->withErrors(['dosya' => 'Yalnızca .csv ya da .xlsx dosyaları yüklenebilir.']);
        }

        try {
            $rows = Spreadsheet::read($file->getRealPath(), $ext);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['dosya' => $e instanceof \RuntimeException ? $e->getMessage() : 'Dosya okunamadı.']);
        }
        if (count($rows) < 2) {
            return back()->withInput()->withErrors(['dosya' => 'Dosyada başlık satırından sonra en az bir veri satırı olmalı.']);
        }
        if (count($rows) - 1 > Importer::MAX_ROWS) {
            return back()->withInput()->withErrors(['dosya' => 'Bir seferde en fazla '.number_format(Importer::MAX_ROWS, 0, ',', '.').' satır aktarılabilir. Dosyayı bölün.']);
        }

        $this->cleanup();
        $token = (string) Str::uuid();
        Storage::disk('local')->putFileAs($this->dir(), $file, $token.'.'.($ext === 'txt' ? 'csv' : $ext));

        return redirect()->route('crm.import.map', ['token' => $token, 'tur' => $data['tur']]);
    }

    public function map(Request $request, string $token): View
    {
        $this->allow();
        $entity = $this->entity($request->query('tur')) ?? abort(404);
        $rows = $this->load($token);
        $header = $rows[0];
        CrmDefaults::ensure();

        return view('crm::import.map', [
            'token' => $token, 'tur' => $entity, 'label' => Importer::ENTITIES[$entity],
            'header' => $header, 'sample' => array_slice($rows, 1, 3), 'count' => count($rows) - 1,
            'fields' => $this->importer->fields($entity), 'map' => old('map', $this->importer->autoMap($entity, $header)),
            'requires' => $this->importer->requiredLabel($entity), 'pipelines' => Pipeline::orderBy('position')->orderBy('id')->get(['id', 'name', 'is_default']),
            'isAdmin' => $this->access->isAdmin(),
        ]);
    }

    public function run(Request $request, string $token): View|RedirectResponse
    {
        $this->allow();
        $entity = $this->entity($request->input('tur')) ?? abort(404);
        $rows = $this->load($token);
        $fields = $this->importer->fields($entity);

        $map = [];
        $used = [];
        foreach ($rows[0] as $i => $_) {
            $key = $request->input("map.$i");
            $key = ($key !== null && $key !== '' && isset($fields[$key])) ? $key : null;
            if ($key !== null && isset($used[$key])) {
                return back()->withInput()->withErrors(['map' => '"'.$fields[$key].'" alanı birden fazla sütuna eşlenmiş. Her alan yalnızca bir sütunla eşleşebilir.']);
            }
            $used[$key ?? ''.$i] = true;
            $map[$i] = $key;
        }
        if ($this->importer->missingRequired($entity, $map)) {
            return back()->withInput()->withErrors(['map' => 'Zorunlu alan eşleştirilmedi: '.$this->importer->requiredLabel($entity).'.']);
        }
        $opts = [
            'dup' => $request->input('dup') === 'add' ? 'add' : 'skip',
            'create_companies' => $request->boolean('create_companies'),
            'pipeline_id' => $request->filled('pipeline_id') ? (int) $request->input('pipeline_id') : null,
        ];

        CrmDefaults::ensure();
        $summary = DB::transaction(fn () => $this->importer->run($entity, array_slice($rows, 1), $map, $opts));

        $reportToken = null;
        if ($summary['report']) {
            $reportToken = (string) Str::uuid();
            $lines = [];
            foreach ($summary['report'] as [$line, $status, $why]) {
                $lines[] = [$line, $status, $why, ...array_map(fn ($c) => (string) $c, $rows[$line - 1])];
            }
            Storage::disk('local')->put($this->dir().'/'.$reportToken.'-rapor.csv', Spreadsheet::csv(['Satır', 'Durum', 'Açıklama', ...$rows[0]], $lines));
        }
        Storage::disk('local')->delete($this->dir().'/'.$token.'.'.$this->ext($token));

        $label = Importer::ENTITIES[$entity];
        $this->audit->tenant('crm.import', "{$label} içe aktarıldı: {$summary['created']} eklendi, {$summary['duplicates']} mükerrer, {$summary['failed']} hatalı.", null, [
            'tur' => $entity, 'toplam' => $summary['total'], 'eklenen' => $summary['created'], 'mukerrer' => $summary['duplicates'], 'hatali' => $summary['failed'],
        ]);

        return view('crm::import.result', ['summary' => $summary, 'label' => $label, 'tur' => $entity, 'reportToken' => $reportToken]);
    }

    public function report(string $token): Response
    {
        $this->allow();
        abort_unless(Str::isUuid($token), 404);
        $path = $this->dir().'/'.$token.'-rapor.csv';
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="crm-aktarma-raporu.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    // ── Yardımcılar ──

    private function allow(): void
    {
        abort_unless($this->access->canWrite(), 403);
    }

    private function entity(mixed $value): ?string
    {
        return is_string($value) && isset(Importer::ENTITIES[$value]) ? $value : null;
    }

    private function dir(): string
    {
        return 'crm-import/'.$this->current->getOrFail()->id;
    }

    private function ext(string $token): string
    {
        foreach (['csv', 'xlsx'] as $ext) {
            if (Storage::disk('local')->exists($this->dir().'/'.$token.'.'.$ext)) {
                return $ext;
            }
        }
        abort(404, 'Yüklenen dosya bulunamadı ya da süresi doldu. Lütfen dosyayı yeniden yükleyin.');
    }

    private function load(string $token): array
    {
        abort_unless(Str::isUuid($token), 404);
        $ext = $this->ext($token);
        try {
            $rows = Spreadsheet::read(Storage::disk('local')->path($this->dir().'/'.$token.'.'.$ext), $ext);
        } catch (\Throwable) {
            abort(404, 'Dosya okunamadı.');
        }
        abort_if(count($rows) < 2, 404);

        return $rows;
    }

    /** Bir günden eski geçici dosyaları siler. */
    private function cleanup(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files($this->dir()) as $f) {
            if ($disk->lastModified($f) < now()->subDay()->getTimestamp()) {
                $disk->delete($f);
            }
        }
    }
}
