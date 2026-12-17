<?php

namespace App\Core\Files\Http;

use App\Core\Audit\AuditLogger;
use App\Core\Files\FileStorage;
use App\Core\Files\Models\StoredFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Dosya indirme ve silme. Dosya yalnızca bu firmada aranır (global scope + RLS): başka firmanınki 404. */
class FileController
{
    public function __construct(private FileStorage $files) {}

    public function download(Request $request, int $file): StreamedResponse
    {
        $stored = StoredFile::findOrFail($file);
        Gate::forUser($request->user('web'))->authorize('files.download', [$stored]);

        return $this->files->download($stored);
    }

    public function destroy(Request $request, int $file, AuditLogger $audit): RedirectResponse
    {
        $stored = StoredFile::findOrFail($file);
        Gate::forUser($request->user('web'))->authorize('files.delete', [$stored]);

        $this->files->delete($stored);
        $audit->tenant('file.deleted', $stored->original_name.' dosyasını sildi', $stored);

        return back()->with('status', $stored->original_name.' silindi.');
    }
}
