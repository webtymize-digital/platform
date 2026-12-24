<?php

namespace Modules\Hrm\Console;

use App\Core\Organizations\Models\Organization;
use App\Core\Tenancy\OrganizationRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use RuntimeException;

/**
 * OrangeHRM'den hazırlanmış aktarım dosyasını bir firmaya yükler (personel, departman, izin türü, geçmiş izinler).
 *
 *   php artisan hrm:orangehrm-aktar <firma-alt-alani> <dosya.json> [--deneme]
 *
 * - Tekrar çalıştırılabilir: kaynak numarası (import_ref) olan kayıtlar atlanır, çift kayıt oluşmaz.
 * - Hiçbir kayıt silinmez ya da değiştirilmez; yalnızca eksik olanlar eklenir.
 * - Ayrılmış personel "ayrıldı" durumunda eklenir, geçmiş izinleri bağlı kalır.
 * - Tüm iş tek işlemde yapılır; --deneme ile hiçbir şey kaydedilmeden rapor verilir.
 */
class ImportOrangeHrm extends Command
{
    protected $signature = 'hrm:orangehrm-aktar {firma : Firmanın alt alan adı (ör. webtymize)} {dosya : Aktarım dosyası (.json)} {--deneme : Hiçbir şey kaydetmeden rapor ver}';

    protected $description = 'OrangeHRM aktarım dosyasından personel, departman ve izin geçmişini yükler';

    private const PART_LABELS = ['full', 'morning', 'afternoon', 'hours'];

    public function handle(OrganizationRunner $runner): int
    {
        $organization = Organization::where('subdomain', (string) $this->argument('firma'))->first();
        if (! $organization) {
            $this->error('Bu alt alan adıyla bir firma bulunamadı.');

            return self::FAILURE;
        }

        $path = (string) $this->argument('dosya');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('Dosya okunamadı: '.$path);

            return self::FAILURE;
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data) || ! isset($data['personel'], $data['izin']) || ! is_array($data['personel']) || ! is_array($data['izin'])) {
            $this->error('Dosya biçimi geçersiz: "personel" ve "izin" listeleri bekleniyor.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('deneme');

        try {
            $report = $runner->run($organization, fn () => $this->import($data, $dry));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(($dry ? 'DENEME (kaydedilmedi) — ' : '')."Firma: {$organization->name}");
        foreach ($report['lines'] as $line) {
            $this->line('  '.$line);
        }
        foreach ($report['warnings'] as $w) {
            $this->warn('  ! '.$w);
        }

        return self::SUCCESS;
    }

    /** @return array{lines: array<int,string>, warnings: array<int,string>} */
    public function import(array $data, bool $dry): array
    {
        $lines = [];
        $warnings = [];

        DB::beginTransaction();

        try {
            // 1) Departmanlar
            $usage = [];
            foreach ($data['personel'] as $p) {
                $name = trim((string) ($p['departman'] ?? ''));
                if ($name === '') {
                    continue;
                }
                // Etkin sayılır: silinmemiş bir pozisyondan gelen en az bir kayıt varsa
                $usage[$name] = ($usage[$name] ?? false) || ! ($p['departman_pasif'] ?? false);
            }

            $depts = [];
            $newDepts = 0;
            foreach ($usage as $name => $active) {
                $d = HrmDepartment::firstOrCreate(['name' => mb_substr($name, 0, 120)], ['is_active' => $active]);
                $newDepts += $d->wasRecentlyCreated ? 1 : 0;
                $depts[$name] = $d->id;
            }
            $lines[] = 'Departman: '.count($usage)." (yeni: {$newDepts})";

            // 2) İzin türleri (OrangeHRM'deki adlarıyla, bakiyesiz)
            $types = [];
            $newTypes = 0;
            foreach (array_unique(array_map(fn ($i) => trim((string) $i['tur']), $data['izin'])) as $typeName) {
                if ($typeName === '') {
                    continue;
                }
                $t = HrmLeaveType::firstOrCreate(['name' => mb_substr($typeName, 0, 100)], ['is_paid' => true, 'accrual' => 'unlimited', 'is_active' => true]);
                $newTypes += $t->wasRecentlyCreated ? 1 : 0;
                $types[$typeName] = $t->id;
            }
            $lines[] = 'İzin türü: '.count($types)." (yeni: {$newTypes})";

            // 3) Personel. Numara başka biriyle çakışırsa -2, -3 eki alır (numara firmada benzersiz olmalı).
            $people = $data['personel'];
            usort($people, fn ($a, $b) => $a['id'] <=> $b['id']);

            $existing = HrmEmployee::whereNotNull('import_ref')->pluck('id', 'import_ref')->all();
            $taken = HrmEmployee::pluck('id', 'employee_number')->all();
            $map = [];   // kaynak id → personel id
            $created = 0;
            $renumbered = [];

            foreach ($people as $p) {
                $ref = 'orangehrm:emp:'.(int) $p['id'];
                if (isset($existing[$ref])) {
                    $map[(int) $p['id']] = $existing[$ref];

                    continue;
                }

                $number = mb_substr(trim((string) $p['numara']), 0, 30);
                $final = $number;
                for ($i = 2; isset($taken[$final]); $i++) {
                    $final = mb_substr($number, 0, 26).'-'.$i;
                }
                if ($final !== $number) {
                    $renumbered[] = trim($p['ad'].' '.$p['soyad'])." ({$number} → {$final})";
                }

                $e = HrmEmployee::create([
                    'employee_number' => $final,
                    'first_name' => mb_substr(trim((string) $p['ad']), 0, 80),
                    'last_name' => mb_substr(trim((string) $p['soyad']), 0, 80),
                    'department_id' => ($p['departman'] ?? null) ? ($depts[trim((string) $p['departman'])] ?? null) : null,
                    'status' => ! empty($p['ayrildi']) ? HrmEmployee::STATUS_LEFT : HrmEmployee::STATUS_ACTIVE,
                    'import_ref' => $ref,
                ]);
                $taken[$final] = $e->id;
                $map[(int) $p['id']] = $e->id;
                $created++;
            }

            // Amirler
            foreach ($data['personel'] as $p) {
                if (empty($p['amir']) || ! isset($map[(int) $p['amir']], $map[(int) $p['id']])) {
                    continue;
                }
                HrmEmployee::whereKey($map[(int) $p['id']])->whereNull('manager_id')->update(['manager_id' => $map[(int) $p['amir']]]);
            }

            $left = count(array_filter($data['personel'], fn ($p) => ! empty($p['ayrildi'])));
            $lines[] = 'Personel: '.count($data['personel'])." (yeni: {$created}, ayrılmış: {$left})";
            if ($renumbered) {
                $warnings[] = 'Aynı personel numarasını paylaşan kişiler yeni numara aldı: '.implode('; ', $renumbered);
            }

            // 4) İzin kayıtları (hepsi onaylı geçmiş kayıt; sebep metni aktarılmaz)
            $done = HrmLeaveRequest::whereNotNull('import_ref')->pluck('id', 'import_ref')->all();
            $leaves = 0;
            $skipped = 0;
            foreach ($data['izin'] as $i) {
                $ref = 'orangehrm:leave:'.(int) $i['id'];
                if (isset($done[$ref])) {
                    $skipped++;

                    continue;
                }
                $employeeId = $map[(int) $i['personel']] ?? null;
                $typeId = $types[trim((string) $i['tur'])] ?? null;
                if (! $employeeId || ! $typeId) {
                    $warnings[] = 'Atlandı (personel ya da tür bulunamadı): izin #'.(int) $i['id'];

                    continue;
                }

                $part = in_array($i['kisim'] ?? 'full', self::PART_LABELS, true) ? $i['kisim'] : 'full';
                HrmLeaveRequest::create([
                    'employee_id' => $employeeId, 'leave_type_id' => $typeId,
                    'start_date' => $i['baslangic'], 'end_date' => $i['bitis'] ?: $i['baslangic'],
                    'day_part' => $part,
                    'start_time' => $part === 'hours' ? ($i['saat_bas'] ?? null) : null,
                    'end_time' => $part === 'hours' ? ($i['saat_bit'] ?? null) : null,
                    'days' => round((float) $i['gun'], 2),
                    'status' => HrmLeaveRequest::APPROVED, 'import_ref' => $ref,
                ]);
                $leaves++;
            }
            $lines[] = "İzin kaydı: {$leaves} eklendi, {$skipped} zaten vardı";

            $noDept = HrmEmployee::whereNotNull('import_ref')->whereNull('department_id')->count();
            if ($noDept > 0) {
                $warnings[] = "{$noDept} aktarılmış personelin departmanı boş (kaynakta yoktu); sonradan elle seçilebilir.";
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $dry ? DB::rollBack() : DB::commit();

        return ['lines' => $lines, 'warnings' => $warnings];
    }
}
