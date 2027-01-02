<?php

namespace Modules\Crm\Support;

use RuntimeException;
use ZipArchive;

/**
 * Hafif CSV / XLSX okuyucu ve yazıcı (üçüncü taraf kütüphane olmadan).
 * Okuma: CSV (UTF-8 ya da Windows-1254, ayırıcı otomatik) ve XLSX (ilk sayfa). Yazma: CSV (UTF-8 BOM, ";") ve XLSX.
 */
class Spreadsheet
{
    public const MAX_XML_BYTES = 30 * 1024 * 1024;

    public static function zipAvailable(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /** @return array<int, array<int, string>> satırlar (ilk satır başlıktır) */
    public static function read(string $path, string $extension): array
    {
        return match (strtolower($extension)) {
            'xlsx' => self::readXlsx($path),
            'csv', 'txt' => self::readCsv($path),
            default => throw new RuntimeException('Desteklenmeyen dosya türü.'),
        };
    }

    public static function readCsv(string $path): array
    {
        $raw = (string) file_get_contents($path);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = (string) iconv('Windows-1254', 'UTF-8//IGNORE', $raw);
        }
        $firstLine = strtok($raw, "\n") ?: '';
        $delimiter = ',';
        $best = -1;
        foreach ([';', ',', "\t"] as $d) {
            $c = substr_count($firstLine, $d);
            if ($c > $best) {
                [$best, $delimiter] = [$c, $d];
            }
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);
        $rows = [];
        while (($r = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            if ($r === [null]) {
                continue; // boş satır
            }
            $rows[] = array_map(fn ($v) => trim((string) $v), $r);
        }
        fclose($stream);

        return $rows;
    }

    public static function readXlsx(string $path): array
    {
        if (! self::zipAvailable()) {
            throw new RuntimeException('Bu sunucuda Excel dosyaları okunamıyor; lütfen CSV kullanın.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Excel dosyası açılamadı.');
        }
        try {
            $shared = [];
            if (($xml = self::entry($zip, 'xl/sharedStrings.xml')) !== null) {
                foreach (self::xml($xml)->si ?? [] as $si) {
                    $text = '';
                    if (isset($si->t)) {
                        $text = (string) $si->t;
                    } else {
                        foreach ($si->r ?? [] as $run) {
                            $text .= (string) $run->t;
                        }
                    }
                    $shared[] = $text;
                }
            }

            $sheetPath = 'xl/worksheets/sheet1.xml';
            if (self::entry($zip, $sheetPath) === null) {
                $sheetPath = null;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if (preg_match('#^xl/worksheets/[^/]+\.xml$#', (string) $name)) {
                        $sheetPath = $name;
                        break;
                    }
                }
            }
            $sheetXml = $sheetPath ? self::entry($zip, $sheetPath) : null;
            if ($sheetXml === null) {
                throw new RuntimeException('Excel dosyasında sayfa bulunamadı.');
            }

            $rows = [];
            foreach (self::xml($sheetXml)->sheetData->row ?? [] as $row) {
                $cells = [];
                $max = -1;
                foreach ($row->c as $c) {
                    $col = self::columnIndex((string) $c['r']);
                    $type = (string) $c['t'];
                    $value = match ($type) {
                        's' => $shared[(int) $c->v] ?? '',
                        'inlineStr' => (string) ($c->is->t ?? ''),
                        'b' => ((string) $c->v) === '1' ? 'Evet' : 'Hayır',
                        default => (string) $c->v,
                    };
                    $cells[$col] = trim($value);
                    $max = max($max, $col);
                }
                if ($max < 0) {
                    continue;
                }
                $line = [];
                for ($i = 0; $i <= $max; $i++) {
                    $line[] = $cells[$i] ?? '';
                }
                if (implode('', $line) === '') {
                    continue;
                }
                $rows[] = $line;
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /** "C5" → 2 */
    private static function columnIndex(string $ref): int
    {
        preg_match('/^([A-Z]+)/', strtoupper($ref), $m);
        $n = 0;
        foreach (str_split($m[1] ?? 'A') as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }

    private static function entry(ZipArchive $zip, string $name): ?string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }
        if ($stat['size'] > self::MAX_XML_BYTES) {
            throw new RuntimeException('Excel dosyası çok büyük.');
        }

        return (string) $zip->getFromName($name);
    }

    private static function xml(string $xml): \SimpleXMLElement
    {
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($prev);
        if ($doc === false) {
            throw new RuntimeException('Excel dosyası okunamadı.');
        }

        return $doc;
    }

    // ── Yazma ──

    /** CSV / Excel'de formül çalıştırmayı önlemek için tehlikeli başlangıçlı hücreleri etkisizleştirir. */
    public static function safe(mixed $value): string
    {
        $s = (string) $value;
        if ($s !== '' && (in_array($s[0], ['=', '@'], true) || (in_array($s[0], ['+', '-'], true) && ! preg_match('/^[+-][\d\s(]/', $s)))) {
            return "'".$s;
        }

        return $s;
    }

    public static function csv(array $header, iterable $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map([self::class, 'safe'], $header), ';', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map([self::class, 'safe'], $row), ';', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /** XLSX dosyasını geçici yola yazar ve yolunu döndürür (çağıran siler). */
    public static function xlsx(array $header, iterable $rows): string
    {
        if (! self::zipAvailable()) {
            throw new RuntimeException('Bu sunucuda Excel dosyası oluşturulamıyor.');
        }
        $esc = fn (string $s) => htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $col = function (int $i): string {
            $s = '';
            for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
                $s = chr(65 + ($i - 1) % 26).$s;
            }

            return $s;
        };
        $line = function (array $cells, int $r) use ($esc, $col) {
            $x = '<row r="'.$r.'">';
            foreach (array_values($cells) as $i => $v) {
                $x .= '<c r="'.$col($i).$r.'" t="inlineStr"><is><t xml:space="preserve">'.$esc(self::safe($v)).'</t></is></c>';
            }

            return $x.'</row>';
        };

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$line($header, 1);
        $r = 2;
        foreach ($rows as $row) {
            $sheet .= $line($row, $r++);
        }
        $sheet .= '</sheetData></worksheet>';

        $path = tempnam(sys_get_temp_dir(), 'crmx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Kayitlar" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        return $path;
    }
}
