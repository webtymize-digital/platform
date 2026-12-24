<?php

namespace Modules\Hrm\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Hrm\Models\HrmBranch;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmEmployeeHistory;
use Modules\Hrm\Models\HrmImport;
use Modules\Hrm\Models\HrmJobTitle;
use Modules\Hrm\Models\HrmPosition;

/**
 * Toplu personel içe aktarma: sütun eşleştirme, önizleme planı (yeni / güncelle / atla / hata) ve uygulama.
 * Plan her çağrıda dosyadan ve güncel kayıtlardan yeniden hesaplanır; uygulama da aynı planı kullanır.
 */
class EmployeeImporter
{
    public const MAX_ROWS = 2000;

    /** alan => [etiket, kabul edilen başlıklar, gereken yetki] */
    public const FIELDS = [
        'employee_number' => ['Personel numarası', ['personel no', 'personel numarası', 'sicil', 'sicil no', 'employee id', 'employee number'], null],
        'first_name' => ['Ad', ['ad', 'adı', 'isim', 'first name', 'firstname'], null],
        'last_name' => ['Soyad', ['soyad', 'soyadı', 'last name', 'lastname', 'surname'], null],
        'national_id' => ['Kimlik numarası', ['tc', 'tc kimlik no', 'tc kimlik numarası', 'kimlik no', 'tckn', 'tc no'], 'alan.kimlik'],
        'birth_date' => ['Doğum tarihi', ['doğum tarihi', 'dogum tarihi', 'doğum'], null],
        'gender' => ['Cinsiyet', ['cinsiyet'], null],
        'marital_status' => ['Medeni durum', ['medeni durum', 'medeni hal'], null],
        'nationality' => ['Uyruk', ['uyruk', 'uyruğu', 'vatandaşlık'], null],
        'phone' => ['Telefon', ['telefon', 'cep', 'cep telefonu', 'gsm'], 'alan.iletisim'],
        'email' => ['E-posta', ['e-posta', 'eposta', 'e posta', 'email', 'mail'], 'alan.iletisim'],
        'address' => ['Adres', ['adres'], 'alan.iletisim'],
        'emergency_name' => ['Acil durum kişisi', ['acil durum kişisi', 'acil kişi', 'acil durum adı'], 'alan.iletisim'],
        'emergency_phone' => ['Acil durum telefonu', ['acil durum telefonu', 'acil telefon'], 'alan.iletisim'],
        'hire_date' => ['İşe giriş tarihi', ['işe giriş tarihi', 'ise giris tarihi', 'işe başlama tarihi', 'işe giriş', 'giriş tarihi'], null],
        'employment_type' => ['Çalışma türü', ['çalışma türü', 'çalışma şekli', 'istihdam türü'], null],
        'department' => ['Departman', ['departman', 'bölüm'], null],
        'position' => ['Pozisyon', ['pozisyon'], null],
        'job_title' => ['Unvan', ['unvan', 'ünvan', 'görev'], null],
        'branch' => ['Şube', ['şube', 'lokasyon', 'konum'], null],
        'manager' => ['Yönetici (personel numarası)', ['yönetici', 'yönetici no', 'yönetici sicil', 'amir'], null],
        'probation_end_date' => ['Deneme süresi bitişi', ['deneme süresi bitişi', 'deneme bitiş'], null],
        'contract_end_date' => ['Sözleşme bitişi', ['sözleşme bitişi', 'sözleşme bitiş tarihi'], null],
    ];

    private const DATES = ['birth_date', 'hire_date', 'probation_end_date', 'contract_end_date'];

    private const LOOKUPS = ['department' => 'department_id', 'position' => 'position_id', 'job_title' => 'job_title_id', 'branch' => 'branch_id'];

    private const TRACKED = ['department_id' => 'department', 'position_id' => 'position', 'job_title_id' => 'job_title', 'branch_id' => 'branch', 'manager_id' => 'manager', 'employment_type' => 'employment_type'];

    public function __construct(private HrmSettings $settings, private HrmAccess $access) {}

    public static function fold(string $s): string
    {
        $s = strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g', 'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c', 'Â' => 'a', 'â' => 'a', 'Î' => 'i', 'î' => 'i', 'Û' => 'u', 'û' => 'u']);

        return (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower($s));
    }

    /** Kullanıcının içe aktarabileceği alanlar (yetkisi olmadığı alan listede yoktur). */
    public function fields(): array
    {
        $out = [];
        foreach (self::FIELDS as $key => $def) {
            if ($def[2] !== null && ! $this->access->can($def[2])) {
                continue;
            }
            if (in_array($key, ['department', 'position', 'job_title', 'branch'], true) && ! $this->settings->moduleEnabled('organizasyon')) {
                continue;
            }
            $out[$key] = $def[0];
        }

        return $out;
    }

    /** Başlıklardan tahmini eşleştirme: alan => sütun sırası. */
    public function autoMap(array $headers): array
    {
        $map = [];
        $used = [];
        foreach (array_keys($this->fields()) as $key) {
            $accepted = array_map([self::class, 'fold'], array_merge([self::FIELDS[$key][0]], self::FIELDS[$key][1]));
            foreach ($headers as $i => $h) {
                if (! isset($used[$i]) && in_array(self::fold((string) $h), $accepted, true)) {
                    $map[$key] = $i;
                    $used[$i] = true;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * @return array{rows: list<array>, counts: array<string,int>, notes: list<string>}
     */
    public function plan(HrmImport $import): array
    {
        $fields = $this->fields();
        $mapping = array_intersect_key((array) ($import->mapping ?? []), $fields);
        $rows = (array) ($import->rows ?? []);
        $manual = $this->settings->personnelNumberMode() === 'manual';

        $names = [];
        $lookups = [];
        foreach ([['department', HrmDepartment::class], ['position', HrmPosition::class], ['job_title', HrmJobTitle::class], ['branch', HrmBranch::class]] as [$key, $model]) {
            foreach ($model::get(['id', 'name']) as $r) {
                $lookups[$key][self::fold($r->name)] = $r->id;
                $names[$key][$r->id] = $r->name;
            }
        }

        $employees = HrmEmployee::get();
        $byNumber = [];
        $byEmail = [];
        foreach ($employees as $e) {
            $byNumber[self::fold((string) $e->employee_number)] = $e;
            if ($e->email) {
                $byEmail[mb_strtolower($e->email)] ??= $e;
            }
        }

        $seenKeys = [];
        $seenNumbers = [];
        $plan = [];
        $counts = ['create' => 0, 'update' => 0, 'skip' => 0, 'error' => 0];
        $notes = [];

        if (isset(self::FIELDS['national_id']) && ! isset($fields['national_id'])) {
            $notes[] = 'Kimlik numarası sütunu için yetkiniz olmadığından aktarılmayacak.';
        }

        foreach ($rows as $idx => $cells) {
            $line = $idx + 2;   // 1. satır başlık
            $get = function (string $key) use ($mapping, $cells): ?string {
                if (! isset($mapping[$key]) || $mapping[$key] === '' || $mapping[$key] === null) {
                    return null;
                }
                $v = trim((string) ($cells[(int) $mapping[$key]] ?? ''));

                return $v === '' ? null : $v;
            };

            $msgs = [];
            $data = [];

            foreach (['first_name', 'last_name', 'nationality', 'phone', 'address', 'emergency_name', 'emergency_phone', 'national_id'] as $k) {
                if (isset($fields[$k]) && ($v = $get($k)) !== null) {
                    $data[$k] = mb_substr($v, 0, ['address' => 500, 'first_name' => 80, 'last_name' => 80, 'nationality' => 60, 'phone' => 30, 'emergency_phone' => 30, 'national_id' => 30][$k] ?? 120);
                }
            }

            if (isset($fields['email']) && ($v = $get('email')) !== null) {
                if (filter_var($v, FILTER_VALIDATE_EMAIL) === false) {
                    $msgs[] = 'E-posta geçersiz.';
                } else {
                    $data['email'] = mb_strtolower($v);
                }
            }

            foreach (self::DATES as $k) {
                if (isset($fields[$k]) && ($v = $get($k)) !== null) {
                    $d = $this->date($v);
                    if ($d === null) {
                        $msgs[] = self::FIELDS[$k][0].' geçersiz (GG.AA.YYYY olmalı).';
                    } elseif ($k === 'birth_date' && $d->gte(Carbon::today())) {
                        $msgs[] = 'Doğum tarihi bugünden önce olmalı.';
                    } else {
                        $data[$k] = $d->toDateString();
                    }
                }
            }

            if (isset($fields['gender']) && ($v = $get('gender')) !== null) {
                $g = ['kadin' => 'kadin', 'k' => 'kadin', 'bayan' => 'kadin', 'female' => 'kadin', 'erkek' => 'erkak', 'e' => 'erkak', 'male' => 'erkak', 'erkak' => 'erkak', 'diger' => 'diger', 'belirtmekistemiyorum' => 'diger'][self::fold($v)] ?? null;
                $g === null ? $msgs[] = 'Cinsiyet tanınmadı: '.$v : $data['gender'] = $g;
            }

            if (isset($fields['marital_status']) && ($v = $get('marital_status')) !== null) {
                $m = ['bekar' => 'bekar', 'evli' => 'evli', 'dul' => 'dul', 'bosanmis' => 'bosanmis'][self::fold($v)] ?? null;
                $m === null ? $msgs[] = 'Medeni durum tanınmadı: '.$v : $data['marital_status'] = $m;
            }

            if (isset($fields['employment_type']) && ($v = $get('employment_type')) !== null) {
                $t = null;
                foreach (HrmEmployee::EMPLOYMENT_TYPES as $key => $label) {
                    if (self::fold($v) === self::fold($label) || self::fold($v) === self::fold($key)) {
                        $t = $key;
                    }
                }
                $t === null ? $msgs[] = 'Çalışma türü tanınmadı: '.$v : $data['employment_type'] = $t;
            }

            foreach (self::LOOKUPS as $field => $column) {
                if (isset($fields[$field]) && ($v = $get($field)) !== null) {
                    $id = $lookups[$field][self::fold($v)] ?? null;
                    $id === null ? $msgs[] = self::FIELDS[$field][0].' bulunamadı: '.$v : $data[$column] = $id;
                }
            }

            if (isset($fields['manager']) && ($v = $get('manager')) !== null) {
                $m = $byNumber[self::fold($v)] ?? null;
                $m === null ? $msgs[] = 'Yönetici personel numarası sistemde yok: '.$v : $data['manager_id'] = $m->id;
            }

            $number = isset($fields['employee_number']) ? $get('employee_number') : null;
            $matchValue = match ($import->match_by) {
                'employee_number' => $number !== null ? self::fold($number) : null,
                'email' => $data['email'] ?? null,
                default => null,
            };
            $existing = null;
            if ($matchValue !== null) {
                $existing = $import->match_by === 'email' ? ($byEmail[$matchValue] ?? null) : ($byNumber[$matchValue] ?? null);
                if (isset($seenKeys[$matchValue])) {
                    $msgs[] = 'Dosyada aynı kayıt tekrar ediyor (satır '.$seenKeys[$matchValue].').';
                } else {
                    $seenKeys[$matchValue] = $line;
                }
            }

            $name = trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? ''));
            $action = 'create';

            if ($existing && $msgs === []) {
                $name = $existing->fullName();
                if ($import->mode === 'create_only') {
                    $action = 'skip';
                    $msgs[] = 'Zaten kayıtlı, atlandı.';
                } else {
                    $changes = $this->changes($existing, $data);
                    $data = $changes;
                    if ($changes === []) {
                        $action = 'skip';
                        $msgs[] = 'Değişiklik yok.';
                    } else {
                        $action = 'update';
                    }
                }
            } elseif (! $existing) {
                foreach (['first_name' => 'Ad', 'last_name' => 'Soyad'] as $k => $label) {
                    if (! isset($data[$k])) {
                        $msgs[] = $label.' boş olamaz.';
                    }
                }

                if ($number !== null) {
                    $f = self::fold($number);
                    if (isset($byNumber[$f])) {
                        $msgs[] = 'Bu personel numarası zaten kullanılıyor: '.$number;
                    } elseif (isset($seenNumbers[$f])) {
                        $msgs[] = 'Personel numarası dosyada tekrar ediyor: '.$number;
                    } else {
                        $seenNumbers[$f] = $line;
                        $data['employee_number'] = mb_substr($number, 0, 30);
                    }
                } elseif ($manual) {
                    $msgs[] = 'Personel numarası gerekli (numaralandırma elle).';
                }
            }

            if ($msgs !== [] && $action !== 'skip') {
                $action = 'error';
            }

            $counts[$action]++;
            $plan[] = ['line' => $line, 'action' => $action, 'name' => $name !== '' ? $name : '—', 'messages' => $msgs, 'data' => $data, 'id' => $existing?->id];
        }

        return ['rows' => $plan, 'counts' => $counts, 'notes' => $notes, 'names' => $names];
    }

    /** Uygular; yalnızca yeni ve güncellenecek satırları işler, hatalı satırlar atlanır. */
    public function commit(HrmImport $import, ?int $userId): array
    {
        $result = $this->plan($import);
        $names = $result['names'];
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($result, $names, $userId, &$created, &$updated) {
            foreach ($result['rows'] as $row) {
                if ($row['action'] === 'create') {
                    $data = $row['data'];
                    $data['employee_number'] = $data['employee_number'] ?? EmployeeNumbers::next();
                    $data['status'] = HrmEmployee::STATUS_ACTIVE;
                    $e = HrmEmployee::create($data);
                    $date = $e->hire_date?->toDateString() ?? now()->toDateString();
                    $this->history($e, 'status', null, 'İşe girdi', $date, $userId);
                    foreach (self::TRACKED as $column => $field) {
                        if ($e->{$column} !== null) {
                            $this->history($e, $field, null, $this->label($column, $e->{$column}, $names), $date, $userId);
                        }
                    }
                    $created++;
                } elseif ($row['action'] === 'update') {
                    $e = HrmEmployee::findOrFail($row['id']);
                    $old = $e->only(array_keys(self::TRACKED));
                    $e->fill($row['data'])->save();
                    foreach (self::TRACKED as $column => $field) {
                        if (array_key_exists($column, $row['data']) && $old[$column] !== $e->{$column}) {
                            $this->history($e, $field, $this->label($column, $old[$column], $names), $this->label($column, $e->{$column}, $names), now()->toDateString(), $userId);
                        }
                    }
                    $updated++;
                }
            }
        });

        $errors = [];
        foreach ($result['rows'] as $row) {
            if ($row['action'] === 'error') {
                $errors[] = ['line' => $row['line'], 'name' => $row['name'], 'message' => implode(' ', $row['messages'])];
            }
        }

        return ['created' => $created, 'updated' => $updated, 'skipped' => $result['counts']['skip'], 'errors' => array_slice($errors, 0, 1000), 'error_count' => count($errors)];
    }

    private function changes(HrmEmployee $e, array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if ($k === 'employee_number') {
                continue;
            }
            $cur = $e->{$k};
            $cur = $cur instanceof \DateTimeInterface ? $cur->format('Y-m-d') : $cur;
            if ((string) $cur !== (string) $v) {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    private function date(string $v): ?Carbon
    {
        foreach (['d.m.Y', 'd/m/Y', 'd-m-Y', 'Y-m-d', 'j.n.Y', 'j/n/Y'] as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $v);
            } catch (\Throwable) {
                continue;
            }
            if ($d !== false && $d->format($format) === $v && $d->year >= 1900 && $d->year <= 2100) {
                return $d;
            }
        }

        return null;
    }

    private function history(HrmEmployee $e, string $field, ?string $from, ?string $to, string $date, ?int $userId): void
    {
        HrmEmployeeHistory::create([
            'employee_id' => $e->id, 'field' => $field, 'from_label' => $from, 'to_label' => $to,
            'effective_date' => $date, 'note' => 'Toplu içe aktarma', 'changed_by_user_id' => $userId,
        ]);
    }

    private function label(string $column, mixed $id, array $names): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }
        if ($column === 'employment_type') {
            return HrmEmployee::EMPLOYMENT_TYPES[$id] ?? (string) $id;
        }
        if ($column === 'manager_id') {
            return HrmEmployee::find($id)?->fullName();
        }
        $key = array_search($column, self::LOOKUPS, true);

        return $names[$key][$id] ?? null;
    }
}
