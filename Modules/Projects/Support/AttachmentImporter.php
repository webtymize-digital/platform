<?php

namespace Modules\Projects\Support;

use App\Core\Files\FileStorage;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Projects\Models\ProjectTask;

/**
 * Kanboard ek dosyalarını görevlere bağlar. Girdi: aktarım JSON'u (dosya adları ve yolları) + Kanboard "data/files" klasöründen
 * hazırlanmış zip. Zip'in içeriği diske açılmaz; her dosya tek tek okunur ve ortak dosya servisinden (tür, boyut ve depolama
 * kuralları dahil) geçirilir. Aynı zip'i tekrar yüklemek çift kayıt oluşturmaz: aktarılan dosyanın adı görevin "eski ekler"
 * listesinden düşer, listede kalmayan dosya atlanır.
 */
class AttachmentImporter
{
    private const MAX_PROBLEMS = 60;

    public function __construct(private FileStorage $files) {}

    /** @return array{total:int, stored:int, existing:int, notInZip:int, skippedTask:int, problems:array<int,string>, storageFull:bool} */
    public function run(array $data, string $zipPath): array
    {
        $records = $data['files'] ?? [];
        if ($records === [] || ! isset($records[0]['path'])) {
            throw new \InvalidArgumentException('Bu aktarım dosyasında ek dosya yolları yok. Güncel kanboard-aktarim.json dosyasını kullanın.');
        }
        if (! class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Sunucuda zip desteği yok.');
        }
        $zip = new \ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new \InvalidArgumentException('Zip dosyası açılamadı. Dosyanın bozuk olmadığından emin olun.');
        }

        // Zip içindeki dosyaları son üç yol parçasına (tasks/<görev>/<kod>) göre indeksle: kök klasör adı fark etmez
        $index = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }
            $index[$this->key($name)] = $i;
        }

        $tasks = ProjectTask::whereIn('kanboard_id', collect($records)->pluck('task_id')->unique()->all())->get()->keyBy('kanboard_id');
        $report = ['total' => count($records), 'stored' => 0, 'existing' => 0, 'notInZip' => 0, 'skippedTask' => 0, 'problems' => [], 'storageFull' => false];
        $legacy = [];

        foreach ($records as $rec) {
            $task = $tasks[$rec['task_id']] ?? null;
            if (! $task) {
                $report['skippedTask']++;
                continue;
            }
            $legacy[$task->id] ??= $task->legacy_files ?? [];
            $name = (string) ($rec['name'] ?? 'dosya');

            $pos = array_search($name, $legacy[$task->id], true);
            if ($pos === false) {
                $report['existing']++;
                continue;
            }
            $idx = $index[$this->key((string) $rec['path'])] ?? null;
            if ($idx === null) {
                $report['notInZip']++;
                continue;
            }

            $problem = $this->import($zip, $idx, $name, $task, (int) ($rec['date'] ?? 0));
            if ($problem === null) {
                $report['stored']++;
                array_splice($legacy[$task->id], (int) $pos, 1);
            } else {
                $this->problem($report, "{$name}: {$problem}");
                if (str_contains($problem, 'Depolama alanınız dolu')) {
                    $report['storageFull'] = true;
                    break;
                }
            }
        }
        $zip->close();

        foreach ($legacy as $taskId => $names) {
            ProjectTask::whereKey($taskId)->update(['legacy_files' => $names === [] ? null : json_encode(array_values($names), JSON_UNESCAPED_UNICODE)]);
        }

        return $report;
    }

    /** Dosyayı zip'ten okuyup ortak servise verir. Dönen değer: null = tamam, string = atlanma nedeni. */
    private function import(\ZipArchive $zip, int $idx, string $name, ProjectTask $task, int $date): ?string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! in_array($ext, FileStorage::ALLOWED, true)) {
            return 'bu dosya türü desteklenmiyor';
        }
        $cap = FileStorage::MAX_KB * 1024;
        $stat = $zip->statIndex($idx);
        if (($stat['size'] ?? 0) > $cap) {
            return 'dosya '.(FileStorage::MAX_KB / 1024).' MB sınırından büyük';
        }

        $in = $zip->getStream((string) $zip->getNameIndex($idx));
        if (! $in) {
            return 'zip içinden okunamadı';
        }
        $tmp = tempnam(sys_get_temp_dir(), 'kbf');
        try {
            $out = fopen($tmp, 'wb');
            $copied = stream_copy_to_stream($in, $out, $cap + 1);
            fclose($out);
            fclose($in);
            if ($copied > $cap) {
                return 'dosya '.(FileStorage::MAX_KB / 1024).' MB sınırından büyük';
            }

            try {
                $stored = $this->files->store(new UploadedFile($tmp, $name, null, null, true), $task);
            } catch (ValidationException $e) {
                return (string) collect($e->errors())->flatten()->first();
            }
            if ($date > 0) {
                try {
                    $stored->forceFill(['created_at' => Carbon::createFromTimestamp($date, 'Europe/Istanbul')])->save();
                } catch (\Throwable) {
                    // tarih korunamadıysa dosya yine de aktarılmıştır
                }
            }

            return null;
        } finally {
            @unlink($tmp);
        }
    }

    private function key(string $path): string
    {
        $parts = array_values(array_filter(explode('/', str_replace('\\', '/', $path)), fn ($p) => $p !== ''));

        return implode('/', array_slice($parts, -3));
    }

    private function problem(array &$report, string $text): void
    {
        if (count($report['problems']) < self::MAX_PROBLEMS) {
            $report['problems'][] = $text;
        }
    }
}
