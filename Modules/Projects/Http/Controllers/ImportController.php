<?php

namespace Modules\Projects\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\Projects\Support\AttachmentImporter;
use Modules\Projects\Support\KanboardImporter;
use Modules\Projects\Support\ProjectsAccess;

/** Kanboard aktarımı: dosyayı yükle → önizle (kişi eşleşmesi, sayılar, uyarılar) → onayla → rapor. Yalnızca sistem yöneticisi. */
class ImportController
{
    public function __construct(private ProjectsAccess $access, private KanboardImporter $importer, private CurrentOrganization $current, private AuditLogger $audit, private AttachmentImporter $attachments) {}

    public function index(): View
    {
        $this->authorizeAdmin();

        return view('projects::import.index');
    }

    public function upload(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();
        $request->validate(['file' => ['required', 'file', 'max:20480']], ['file.required' => 'Bir aktarım dosyası seçin.', 'file.max' => 'Dosya en fazla 20 MB olabilir.']);

        $json = (string) file_get_contents($request->file('file')->getRealPath());
        try {
            $this->importer->parse($json);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $token = bin2hex(random_bytes(16));
        Storage::disk('local')->put($this->path($token), $json);

        return redirect()->route('projects.import.preview', $token);
    }

    public function filesForm(): View
    {
        $this->authorizeAdmin();

        return view('projects::import.files', ['report' => null]);
    }

    /** Kanboard ek dosyaları: aktarım JSON'u + data/files zip'i. Aynı zip tekrar yüklenirse çift kayıt olmaz. */
    public function filesRun(Request $request): View|RedirectResponse
    {
        $this->authorizeAdmin();
        $request->validate([
            'json' => ['required', 'file', 'max:20480'],
            'zip' => ['required', 'file', 'mimes:zip', 'max:102400'],
        ], [
            'json.required' => 'Aktarım dosyasını (kanboard-aktarim.json) seçin.', 'zip.required' => 'Ek dosyaların zip dosyasını seçin.',
            'zip.mimes' => 'Ek dosyalar zip olarak yüklenmeli.', 'zip.max' => 'Zip en fazla 100 MB olabilir. Betikle parçalara bölüp tek tek yükleyin.',
        ]);

        try {
            $data = $this->importer->parse((string) file_get_contents($request->file('json')->getRealPath()));
            @set_time_limit(300);
            $report = $this->attachments->run($data, $request->file('zip')->getRealPath());
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return back()->withErrors(['zip' => $e->getMessage()]);
        }

        $this->audit->tenant('projects.kanboard.files_imported', 'Kanboard ek dosyaları aktarıldı', null, array_diff_key($report, ['problems' => 1]));

        return view('projects::import.files', ['report' => $report]);
    }

    public function preview(string $token): View
    {
        $this->authorizeAdmin();
        $data = $this->load($token);

        return view('projects::import.preview', ['token' => $token, 'preview' => $this->importer->preview($data), 'report' => null]);
    }

    public function run(string $token): View
    {
        $this->authorizeAdmin();
        $data = $this->load($token);
        $report = $this->importer->import($data, (int) $this->access->membershipId());
        Storage::disk('local')->delete($this->path($token));

        $this->audit->tenant('projects.kanboard.imported', 'Kanboard verisi aktarıldı', null, $report);

        return view('projects::import.preview', ['token' => $token, 'preview' => null, 'report' => $report]);
    }

    private function load(string $token): array
    {
        abort_unless(preg_match('/^[a-f0-9]{32}$/', $token) === 1, 404);
        abort_unless(Storage::disk('local')->exists($this->path($token)), 404);

        return $this->importer->parse(Storage::disk('local')->get($this->path($token)));
    }

    private function path(string $token): string
    {
        return 'projects-import/'.$this->current->id().'-'.$token.'.json';
    }

    private function authorizeAdmin(): void
    {
        abort_unless($this->access->isAdmin(), 403);
    }
}
