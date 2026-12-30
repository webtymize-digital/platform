<?php

namespace Modules\Projects\Support;

use App\Core\Files\FileStorage;
use App\Core\Files\Models\StoredFile;
use Modules\Projects\Models\ProjectTask;

/** Görev ekleri: görev ya da proje silinince dosyalar diskten de silinir (sahipsiz dosya kalmaz). */
class TaskFiles
{
    public function __construct(private FileStorage $files) {}

    /** @param array<int,int> $taskIds */
    public function purge(array $taskIds): void
    {
        if ($taskIds === []) {
            return;
        }
        $owner = (new ProjectTask)->getMorphClass();
        foreach (StoredFile::where('owner_type', $owner)->whereIn('owner_id', $taskIds)->get() as $file) {
            try {
                $this->files->delete($file);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
