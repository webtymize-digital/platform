<?php

namespace Modules\Hrm\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV okuma (Excel'den kaydedilmiş dosyalar dahil) ve güvenli yazma. */
final class Csv
{
    public const MAX_BYTES = 2_097_152;

    /** @return array{0: list<string>, 1: list<list<string>>} başlıklar ve satırlar */
    public static function parse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1254');
        }

        $firstLine = (string) strtok($content, "\n");
        $delimiter = ';';
        $best = -1;
        foreach ([';', ',', "\t"] as $d) {
            $n = substr_count($firstLine, $d);
            if ($n > $best) {
                $best = $n;
                $delimiter = $d;
            }
        }

        $h = fopen('php://temp', 'r+');
        fwrite($h, $content);
        rewind($h);

        $all = [];
        while (($r = fgetcsv($h, null, $delimiter, '"', '')) !== false) {
            $r = array_map(fn ($c) => trim((string) $c), $r);
            if (implode('', $r) === '') {
                continue;
            }
            $all[] = $r;
        }
        fclose($h);

        $headers = array_shift($all) ?? [];

        return [$headers, array_values($all)];
    }

    /** Excel'de formül olarak çalışmaması için ' öneki; gerekirse tırnaklar. */
    public static function cell(mixed $v): string
    {
        $v = (string) $v;
        $v = preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;

        return preg_match('/[;"\r\n]/', $v) ? '"'.str_replace('"', '""', $v).'"' : $v;
    }

    public static function line(array $cells): string
    {
        return implode(';', array_map([self::class, 'cell'], $cells))."\n";
    }

    /** @param iterable<array> $rows ilk satır başlıktır */
    public static function download(string $filename, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            echo "\xEF\xBB\xBF";
            foreach ($rows as $row) {
                echo self::line($row);
            }
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
