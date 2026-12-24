<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmImport;
use Modules\Hrm\Support\Csv;
use Modules\Hrm\Support\EmployeeImporter;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Modül 15: toplu personel içe aktarma (CSV) — yükle, eşleştir, önizle, uygula, hata raporu. */
class ImportController
{
    use AuthorizesHrm;

    public function __construct(
        private HrmAccess $access, private HrmSettings $settings, private EmployeeAccess $scope,
        private AuditLogger $audit, private EmployeeImporter $importer,
    ) {}

    public function index(Request $request): View
    {
        $this->allow($request, 'entegrasyon.view');

        return view('hrm::entegrasyon.index', [
            'canImport' => $this->canImport(),
            'enabled' => $this->settings->featureEnabled('entegrasyon', 'ice_aktar'),
            'imports' => HrmImport::where('status', '!=', 'discarded')->orderByDesc('id')->limit(30)->get(),
            'canExport' => $this->access->can('entegrasyon.export') && $this->settings->featureEnabled('entegrasyon', 'disa_aktar'),
        ]);
    }

    public function template(Request $request): StreamedResponse
    {
        $this->gate($request);

        $headers = ['Personel numarası', 'Ad', 'Soyad', 'Doğum tarihi', 'Cinsiyet', 'Telefon', 'E-posta', 'İşe giriş tarihi', 'Departman', 'Pozisyon', 'Çalışma türü'];

        return Csv::download('personel-sablonu.csv', [$headers, ['', 'Ayşe', 'Örnek', '15.04.1990', 'Kadın', '05001112233', 'ayse.ornek@firma.com', '01.02.2024', 'Üretim', 'Operatör', 'Tam zamanlı']]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $this->gate($request);

        $request->validate(['dosya' => ['required', 'file', 'max:2048']], [
            'dosya.required' => 'Bir CSV dosyası seçin.', 'dosya.file' => 'Geçerli bir dosya seçin.', 'dosya.max' => 'Dosya en fazla 2 MB olabilir.',
        ]);

        $file = $request->file('dosya');
        if (! in_array(strtolower($file->getClientOriginalExtension()), ['csv', 'txt'], true)) {
            return back()->withErrors(['dosya' => 'Yalnızca CSV dosyası yüklenebilir. Excel dosyanızı “CSV (UTF-8)” olarak kaydedin.']);
        }

        [$headers, $rows] = Csv::parse((string) file_get_contents($file->getRealPath()));

        if ($headers === [] || $rows === []) {
            return back()->withErrors(['dosya' => 'Dosyada başlık satırı ve en az bir veri satırı olmalı.']);
        }
        if (count($rows) > EmployeeImporter::MAX_ROWS) {
            return back()->withErrors(['dosya' => 'Bir seferde en fazla '.EmployeeImporter::MAX_ROWS.' satır aktarılabilir.']);
        }

        $import = HrmImport::create([
            'file_name' => mb_substr(basename($file->getClientOriginalName()), 0, 190), 'headers' => $headers, 'rows' => $rows, 'row_count' => count($rows),
            'mapping' => $this->importer->autoMap($headers), 'match_by' => 'employee_number', 'mode' => 'create_only',
            'created_by_user_id' => $request->user('web')->id,
        ]);

        return redirect()->route('hrm.entegrasyon.show', ['id' => $import->id]);
    }

    public function show(Request $request, int $id): View
    {
        $this->gate($request);
        $import = HrmImport::findOrFail($id);
        abort_if($import->status === 'discarded', 404);

        $plan = $import->status === 'uploaded' ? $this->importer->plan($import) : null;

        return view('hrm::entegrasyon.show', [
            'import' => $import, 'fields' => $this->importer->fields(), 'plan' => $plan,
            'sample' => $import->status === 'uploaded' ? array_slice((array) $import->rows, 0, 3) : [],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->gate($request);
        $import = HrmImport::findOrFail($id);
        abort_unless($import->status === 'uploaded', 404);

        $request->validate([
            'eslesme' => ['required', Rule::in(array_keys(HrmImport::MATCH_LABELS))],
            'mod' => ['required', Rule::in(array_keys(HrmImport::MODE_LABELS))],
            'sutun' => ['nullable', 'array'],
        ]);

        $fields = $this->importer->fields();
        $count = count($import->headers);
        $mapping = [];
        foreach ((array) $request->input('sutun', []) as $key => $col) {
            if (isset($fields[$key]) && $col !== null && $col !== '' && ctype_digit((string) $col) && (int) $col < $count) {
                $mapping[$key] = (int) $col;
            }
        }

        $import->update(['mapping' => $mapping, 'match_by' => $request->input('eslesme'), 'mode' => $request->input('mod')]);

        return redirect()->route('hrm.entegrasyon.show', ['id' => $import->id])->with('status', 'Eşleştirme güncellendi, önizleme yenilendi.');
    }

    public function apply(Request $request, int $id): RedirectResponse
    {
        $this->gate($request);
        $import = HrmImport::findOrFail($id);
        abort_unless($import->status === 'uploaded', 404);

        $result = $this->importer->commit($import, $request->user('web')->id);

        $import->update(['status' => 'done', 'rows' => null, 'summary' => $result]);

        $this->audit->tenant('hrm.employee_changed', "Toplu içe aktarma uygulandı: {$result['created']} yeni, {$result['updated']} güncelleme.", null, [
            'tur' => 'toplu_ice_aktarma', 'yeni' => $result['created'], 'guncellenen' => $result['updated'], 'atlanan' => $result['skipped'], 'hata' => $result['error_count'],
        ]);

        return redirect()->route('hrm.entegrasyon.show', ['id' => $import->id])->with('status', 'İçe aktarma tamamlandı.');
    }

    public function errors(Request $request, int $id): StreamedResponse
    {
        $this->gate($request);
        $import = HrmImport::findOrFail($id);
        abort_unless($import->status === 'done', 404);

        $rows = [['Satır', 'Ad Soyad', 'Hata']];
        foreach ((array) ($import->summary['errors'] ?? []) as $e) {
            $rows[] = [$e['line'], $e['name'], $e['message']];
        }

        return Csv::download('ice-aktarma-hatalari.csv', $rows);
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->gate($request);
        $import = HrmImport::findOrFail($id);
        abort_unless($import->status === 'uploaded', 404);

        $import->update(['status' => 'discarded', 'rows' => null]);

        return redirect()->route('hrm.entegrasyon.index')->with('status', 'İçe aktarmadan vazgeçildi; yüklenen veri silindi.');
    }

    private function canImport(): bool
    {
        return $this->access->can('entegrasyon.create') && $this->access->can('personel.create') && $this->scope->seesAll();
    }

    private function gate(Request $request): void
    {
        $this->allow($request, 'entegrasyon.view');
        abort_unless($this->settings->featureEnabled('entegrasyon', 'ice_aktar'), 404);
        abort_unless($this->canImport(), 403);
    }
}
