<?php

namespace Modules\Crm\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\Contact;
use Modules\Crm\Models\CrmOption;
use Modules\Crm\Models\Lead;
use Modules\Crm\Models\Opportunity;
use Modules\Crm\Models\Pipeline;
use Modules\Crm\Models\Stage;

/**
 * CSV / Excel içe aktarma: sütun eşleştirme, zorunlu alan denetimi, mükerrer tespiti, hatalı satır raporu.
 * EspoCRM dışa aktarımındaki sütun adları (ör. "First Name", "accountName", "assignedUserName") otomatik eşleşir.
 */
class Importer
{
    public const MAX_ROWS = 5000;

    public const ENTITIES = ['companies' => 'Şirketler', 'contacts' => 'Kişiler', 'leads' => 'Potansiyeller', 'opportunities' => 'Fırsatlar'];

    /** alan anahtarı => [etiket, takma adlar (sütun başlığı olarak tanınanlar)] */
    private const FIELDS = [
        'companies' => [
            'name' => ['Şirket Adı', ['Şirket', 'Şirket Adı', 'Firma', 'Firma Adı', 'Ad', 'İsim', 'Name', 'Account Name', 'Account']],
            'category' => ['Kategori', ['Kategori', 'Category', 'Type', 'Tip']],
            'sector' => ['Sektör', ['Sektör', 'Industry', 'Sector']],
            'website' => ['Web Sitesi', ['Web Sitesi', 'Website', 'Web', 'Site', 'URL']],
            'phone' => ['Telefon', ['Telefon', 'Phone', 'Phone Number', 'Tel', 'phoneNumber']],
            'email' => ['E-posta', ['E-posta', 'Eposta', 'Email', 'Email Address', 'Mail', 'emailAddress']],
            'country' => ['Ülke', ['Ülke', 'Country', 'Billing Address Country', 'billingAddressCountry']],
            'city' => ['Şehir', ['Şehir', 'İl', 'City', 'Billing Address City', 'billingAddressCity']],
            'address' => ['Adres', ['Adres', 'Address', 'Billing Address Street', 'billingAddressStreet']],
            'owner' => ['Sorumlu', ['Sorumlu', 'Assigned User', 'Assigned User Name', 'assignedUserName', 'Atanan Kullanıcı']],
            'labels' => ['Etiketler', ['Etiketler', 'Etiket', 'Labels', 'Tags']],
            'notes' => ['Notlar', ['Notlar', 'Not', 'Notes', 'Description', 'Açıklama']],
        ],
        'contacts' => [
            'first_name' => ['Ad', ['Ad', 'Adı', 'First Name', 'firstName']],
            'last_name' => ['Soyad', ['Soyad', 'Soyadı', 'Last Name', 'lastName']],
            'full_name' => ['Ad Soyad (tek sütun)', ['Ad Soyad', 'Adı Soyadı', 'Full Name', 'Name', 'İsim']],
            'company' => ['Şirket', ['Şirket', 'Şirket Adı', 'Firma', 'Account Name', 'accountName', 'Account']],
            'position' => ['Unvan', ['Unvan', 'Pozisyon', 'Title', 'Job Title']],
            'email' => ['E-posta', ['E-posta', 'Eposta', 'Email', 'Email Address', 'Mail', 'emailAddress']],
            'phone' => ['Telefon', ['Telefon', 'Phone', 'Phone Number', 'Tel', 'phoneNumber']],
            'alt_contact' => ['Alternatif İletişim', ['Alternatif İletişim', 'Alternatif Telefon', 'Mobile', 'Phone Mobile']],
            'country' => ['Ülke', ['Ülke', 'Country', 'Address Country', 'addressCountry']],
            'city' => ['Şehir', ['Şehir', 'İl', 'City', 'Address City', 'addressCity']],
            'address' => ['Adres', ['Adres', 'Address', 'Address Street', 'addressStreet']],
            'owner' => ['Sorumlu', ['Sorumlu', 'Assigned User', 'Assigned User Name', 'assignedUserName', 'Atanan Kullanıcı']],
            'labels' => ['Etiketler', ['Etiketler', 'Etiket', 'Labels', 'Tags']],
            'notes' => ['Notlar', ['Notlar', 'Not', 'Notes', 'Description', 'Açıklama']],
        ],
        'leads' => [
            'first_name' => ['Ad', ['Ad', 'Adı', 'First Name', 'firstName']],
            'last_name' => ['Soyad', ['Soyad', 'Soyadı', 'Last Name', 'lastName']],
            'full_name' => ['Ad Soyad (tek sütun)', ['Ad Soyad', 'Adı Soyadı', 'Full Name', 'Name', 'İsim']],
            'company_name' => ['Şirket', ['Şirket', 'Şirket Adı', 'Firma', 'Company', 'Company Name', 'Account Name', 'accountName']],
            'email' => ['E-posta', ['E-posta', 'Eposta', 'Email', 'Email Address', 'Mail', 'emailAddress']],
            'phone' => ['Telefon', ['Telefon', 'Phone', 'Phone Number', 'Tel', 'phoneNumber']],
            'source' => ['Kaynak', ['Kaynak', 'Source', 'Lead Source']],
            'status' => ['Durum', ['Durum', 'Status']],
            'interest' => ['İlgilenilen Ürün/Hizmet', ['İlgilenilen Ürün/Hizmet', 'İlgi Alanı', 'İlgilenilen']],
            'last_contact_on' => ['Son İletişim', ['Son İletişim', 'Son İletişim Tarihi', 'Last Contact']],
            'next_follow_up_on' => ['Sonraki Takip', ['Sonraki Takip', 'Sonraki Takip Tarihi', 'Next Follow Up']],
            'owner' => ['Sorumlu', ['Sorumlu', 'Assigned User', 'Assigned User Name', 'assignedUserName', 'Atanan Kullanıcı']],
            'labels' => ['Etiketler', ['Etiketler', 'Etiket', 'Labels', 'Tags']],
            'notes' => ['Notlar', ['Notlar', 'Not', 'Notes', 'Description', 'Açıklama']],
        ],
        'opportunities' => [
            'name' => ['Fırsat Adı', ['Fırsat Adı', 'Fırsat', 'Ad', 'İsim', 'Name']],
            'pipeline' => ['Satış Hattı', ['Satış Hattı', 'Pipeline']],
            'stage' => ['Aşama', ['Aşama', 'Stage']],
            'amount' => ['Tutar', ['Tutar', 'Amount']],
            'currency' => ['Para Birimi', ['Para Birimi', 'Currency', 'Amount Currency', 'amountCurrency']],
            'expected_close_date' => ['Tahmini Kapanış', ['Tahmini Kapanış', 'Beklenen Kapanış', 'Close Date', 'closeDate']],
            'probability' => ['Olasılık', ['Olasılık', 'Probability']],
            'company' => ['Şirket', ['Şirket', 'Firma', 'Account Name', 'accountName', 'Account']],
            'contact' => ['Kişi', ['Kişi', 'Contact', 'Contact Name', 'contactName']],
            'source' => ['Kaynak', ['Kaynak', 'Lead Source', 'leadSource', 'Source']],
            'owner' => ['Sorumlu', ['Sorumlu', 'Assigned User', 'Assigned User Name', 'assignedUserName', 'Atanan Kullanıcı']],
            'notes' => ['Notlar', ['Notlar', 'Not', 'Notes', 'Description', 'Açıklama']],
        ],
    ];

    /** Her biri tek başına yeterli olan zorunlu alan grupları: ["name"] ya da ["first_name" veya "full_name"]. */
    private const REQUIRED = [
        'companies' => [['name']],
        'contacts' => [['first_name', 'full_name']],
        'leads' => [['first_name', 'full_name']],
        'opportunities' => [['name']],
    ];

    private array $cache = [];

    private ?string $entity = null;

    public function __construct(private CrmAccess $access) {}

    public static function norm(string $s): string
    {
        $s = strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ö' => 'o', 'ö' => 'o', 'Ü' => 'u', 'ü' => 'u', 'Ş' => 's', 'ş' => 's', 'Ç' => 'c', 'ç' => 'c', 'Ğ' => 'g', 'ğ' => 'g']);

        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($s));
    }

    public function fields(string $entity): array
    {
        return array_map(fn ($f) => $f[0], self::FIELDS[$entity]);
    }

    public function requiredLabel(string $entity): string
    {
        return collect(self::REQUIRED[$entity])->map(fn ($g) => collect($g)->map(fn ($k) => self::FIELDS[$entity][$k][0])->implode(' ya da '))->implode(', ');
    }

    public function missingRequired(string $entity, array $map): bool
    {
        $mapped = array_filter(array_values($map));
        foreach (self::REQUIRED[$entity] as $group) {
            if (! array_intersect($group, $mapped)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, ?string> sütun indeksi => alan anahtarı */
    public function autoMap(string $entity, array $header): array
    {
        $lookup = [];
        foreach (self::FIELDS[$entity] as $key => [, $aliases]) {
            $lookup[self::norm($key)] ??= $key;
            foreach ($aliases as $a) {
                $lookup[self::norm($a)] ??= $key;
            }
        }
        $map = [];
        $used = [];
        foreach ($header as $i => $h) {
            $key = $lookup[self::norm((string) $h)] ?? null;
            if ($key !== null && ! isset($used[$key])) {
                $used[$key] = true;
                $map[$i] = $key;
            } else {
                $map[$i] = null;
            }
        }
        // Ad ve Soyad ayrı sütunda varsa "tek sütun" alanını kullanma
        if (in_array('first_name', $map, true) && ($i = array_search('full_name', $map, true)) !== false) {
            $map[$i] = null;
        }

        return $map;
    }

    /** Şablon dosyası: başlıklar + örnek satır. */
    public function template(string $entity): array
    {
        $header = array_values(array_map(fn ($f) => $f[0], array_filter(self::FIELDS[$entity], fn ($f, $k) => $k !== 'full_name', ARRAY_FILTER_USE_BOTH)));
        $sample = match ($entity) {
            'companies' => ['Örnek Ticaret A.Ş.', 'Müşteri', 'Yazılım', 'https://ornek.com', '0232 000 00 00', 'info@ornek.com', 'Türkiye', 'İzmir', 'Alsancak Mah.', '', 'vip, 2027', 'Örnek not'],
            'contacts' => ['Ayşe', 'Yılmaz', 'Örnek Ticaret A.Ş.', 'Satın alma', 'ayse@ornek.com', '0532 000 00 00', '', 'Türkiye', 'İzmir', '', '', 'vip', ''],
            'leads' => ['Mehmet', 'Demir', 'Demir Ltd.', 'mehmet@demir.com', '0533 000 00 00', 'Web sitesi', 'Yeni', 'Web sitesi hizmeti', '02.01.2027', '15.01.2027', '', 'sıcak', ''],
            'opportunities' => ['Web sitesi projesi', 'Satış', 'Teklif', '25000', 'TRY', '31.03.2027', '60', 'Örnek Ticaret A.Ş.', 'Ayşe Yılmaz', 'Referans', '', ''],
        };

        return [$header, array_slice($sample, 0, count($header))];
    }

    // ── Çalıştırma ──

    /**
     * @param  array<int, array<int, string>>  $rows  başlıksız veri satırları
     * @param  array<int, ?string>  $map  sütun indeksi => alan
     * @param  array{dup?:string, create_companies?:bool, pipeline_id?:?int}  $opts
     * @return array{total:int, created:int, duplicates:int, failed:int, warnings:array<string,int>, created_companies:int, created_options:int, report:array<int, array{0:int,1:string,2:string}>}
     */
    public function run(string $entity, array $rows, array $map, array $opts): array
    {
        $this->cache = [];
        $this->entity = $entity;
        $summary = ['total' => 0, 'created' => 0, 'duplicates' => 0, 'failed' => 0, 'warnings' => [], 'created_companies' => 0, 'created_options' => 0, 'report' => []];
        $allowDup = ($opts['dup'] ?? 'skip') === 'add';
        $seen = [];

        foreach ($rows as $n => $row) {
            $summary['total']++;
            $line = $n + 2; // 1. satır başlık
            $v = [];
            foreach ($map as $i => $key) {
                if ($key !== null) {
                    $v[$key] = trim((string) ($row[$i] ?? ''));
                }
            }

            try {
                $result = match ($entity) {
                    'companies' => $this->company($v, $opts, $allowDup, $seen, $summary),
                    'contacts' => $this->contact($v, $opts, $allowDup, $seen, $summary),
                    'leads' => $this->lead($v, $allowDup, $seen, $summary),
                    'opportunities' => $this->opportunity($v, $opts, $allowDup, $seen, $summary),
                };
                if ($result === 'dup') {
                    $summary['duplicates']++;
                    $summary['report'][] = [$line, 'Atlandı (mükerrer)', 'Aynı kayıt zaten var ya da dosyada tekrar ediyor.'];
                } else {
                    $summary['created']++;
                }
            } catch (RowError $e) {
                $summary['failed']++;
                $summary['report'][] = [$line, 'Hata', $e->getMessage()];
            }
        }

        return $summary;
    }

    private function warn(array &$summary, string $message): void
    {
        $summary['warnings'][$message] = ($summary['warnings'][$message] ?? 0) + 1;
    }

    private function validate(array $data, array $rules): void
    {
        $messages = [];
        $v = Validator::make($data, $rules, [
            'required' => ':attribute gerekli.', 'email' => ':attribute geçerli bir e-posta adresi olmalı.',
            'max' => ':attribute en fazla :max karakter olabilir.', 'string' => ':attribute metin olmalı.',
        ], $this->entity ? $this->fields($this->entity) : []);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $m) {
                $messages[] = $m;
            }
            throw new RowError(implode(' ', array_slice($messages, 0, 3)));
        }
    }

    // ── Alan çözümleyiciler ──

    private function ownerId(array $v, array &$summary): ?int
    {
        $self = $this->access->membershipId();
        if (! $this->access->isAdmin()) {
            return $self;
        }
        $name = trim($v['owner'] ?? '');
        if ($name === '') {
            return $self;
        }
        $this->cache['owners'] ??= $this->access->assignableMemberships()->flatMap(fn ($m) => [
            mb_strtolower((string) $m->user?->email) => $m->id, mb_strtolower((string) $m->user?->name) => $m->id,
        ])->all();
        $id = $this->cache['owners'][mb_strtolower($name)] ?? null;
        if ($id === null) {
            $this->warn($summary, 'Sorumlusu bulunamayan kayıtlar, içe aktaran kullanıcıya atandı.');
        }

        return $id ?? $self;
    }

    private function option(string $type, string $name, array &$summary): ?int
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $this->cache['opt'][$type] ??= CrmOption::where('type', $type)->get(['id', 'name', 'flag'])->mapWithKeys(fn ($o) => [mb_strtolower($o->name) => $o])->all();
        $found = $this->cache['opt'][$type][mb_strtolower($name)] ?? null;
        if ($found) {
            if ($type === CrmOption::TYPE_LEAD_STATUS && $found->flag === CrmOption::FLAG_CONVERTED) {
                $this->warn($summary, '"Çevrildi" durumu yalnızca çevirme işlemiyle atanır; varsayılan durum kullanıldı.');

                return null;
            }

            return $found->id;
        }
        if (! $this->access->isAdmin()) {
            $this->warn($summary, 'Listede olmayan kategori/sektör/kaynak/durum değerleri (yönetici değilseniz yeni değer eklenemez) boş bırakıldı.');

            return null;
        }
        $o = CrmOption::create(['type' => $type, 'name' => mb_substr($name, 0, 100), 'position' => (int) CrmOption::where('type', $type)->max('position') + 1]);
        $this->cache['opt'][$type][mb_strtolower($name)] = $o;
        $summary['created_options']++;

        return $o->id;
    }

    private function labels(array $v): ?array
    {
        $list = collect(preg_split('/[,;]/u', (string) ($v['labels'] ?? '')))->map(fn ($l) => mb_substr(trim($l), 0, 40))->filter()->unique()->take(12)->values()->all();

        return $list ?: null;
    }

    private function splitName(array &$v): void
    {
        if (($v['first_name'] ?? '') === '' && ($v['full_name'] ?? '') !== '') {
            $full = trim($v['full_name']);
            $pos = mb_strrpos($full, ' ');
            if ($pos === false) {
                $v['first_name'] = $full;
            } else {
                $v['first_name'] = trim(mb_substr($full, 0, $pos));
                $v['last_name'] = trim(mb_substr($full, $pos + 1));
            }
        }
    }

    private function date(?string $s, string $label): ?string
    {
        $s = trim((string) $s);
        if ($s === '') {
            return null;
        }
        if (preg_match('/^\d{5}(\.\d+)?$/', $s) && (float) $s > 20000 && (float) $s < 80000) { // Excel seri tarihi
            return Carbon::create(1899, 12, 30)->addDays((int) $s)->format('Y-m-d');
        }
        foreach (['d.m.Y', 'd/m/Y', 'd-m-Y', 'Y-m-d', 'Y/m/d', 'd.m.Y H:i', 'd/m/Y H:i', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $f) {
            $d = \DateTime::createFromFormat('!'.$f, $s);
            $e = \DateTime::getLastErrors();
            if ($d && (! $e || ($e['warning_count'] === 0 && $e['error_count'] === 0)) && (int) $d->format('Y') >= 1900) {
                return $d->format('Y-m-d');
            }
        }
        throw new RowError("{$label} tarihi anlaşılamadı (\"{$s}\"). GG.AA.YYYY biçimini kullanın.");
    }

    private function amount(?string $s): ?string
    {
        $s = trim((string) $s);
        if ($s === '') {
            return null;
        }
        $s = preg_replace('/[^\d.,\-]/u', '', $s);
        if ($s === '' || str_contains($s, '-')) {
            throw new RowError('Tutar geçersiz.');
        }
        $dot = strrpos($s, '.');
        $comma = strrpos($s, ',');
        if ($dot !== false && $comma !== false) {
            $decimal = $dot > $comma ? '.' : ',';
        } elseif ($comma !== false) {
            $decimal = preg_match('/,\d{1,2}$/', $s) ? ',' : null;
        } elseif ($dot !== false) {
            $decimal = preg_match('/^\d{1,3}(\.\d{3})+$/', $s) ? null : '.';
        } else {
            $decimal = null;
        }
        if ($decimal === ',') {
            $s = str_replace(',', '.', str_replace('.', '', $s));
        } elseif ($decimal === '.') {
            $s = str_replace(',', '', $s);
        } else {
            $s = str_replace(['.', ','], '', $s);
        }
        if (! is_numeric($s) || (float) $s > 999999999999) {
            throw new RowError('Tutar geçersiz.');
        }

        return number_format((float) $s, 2, '.', '');
    }

    private function currency(?string $s): string
    {
        $s = mb_strtoupper(trim((string) $s));

        return match (true) {
            $s === '' || $s === 'TL' || $s === 'TRY' || $s === '₺' => 'TRY',
            $s === 'USD' || $s === '$' => 'USD',
            $s === 'EUR' || $s === '€' => 'EUR',
            default => throw new RowError("Para birimi anlaşılamadı (\"{$s}\"). TRY, USD ya da EUR kullanın."),
        };
    }

    private function requireRules(string $entity, array $attrs): void
    {
        $rules = app(FieldRules::class);
        $errors = [];
        foreach (FieldRules::FIELDS[$entity] as $field => $label) {
            if ($rules->required($entity, $field) && trim((string) ($attrs[$field] ?? '')) === '') {
                $errors[] = "{$label} alanı zorunludur.";
            }
        }
        if ($errors) {
            throw new RowError(implode(' ', $errors));
        }
    }

    // ── Varlıklar ──

    private function companyByName(string $name, bool $create, ?int $owner, array &$summary): ?int
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $this->cache['companies'] ??= $this->access->scope(Company::query())->get(['id', 'name'])->mapWithKeys(fn ($c) => [mb_strtolower($c->name) => $c->id])->all();
        $key = mb_strtolower($name);
        if (isset($this->cache['companies'][$key])) {
            return $this->cache['companies'][$key];
        }
        if (! $create || mb_strlen($name) > 200) {
            $this->warn($summary, 'Sistemde bulunamayan şirket adları boş bırakıldı.');

            return null;
        }
        $c = Company::create(['name' => $name, 'owner_membership_id' => $owner, 'created_by_membership_id' => $this->access->membershipId()]);
        $this->cache['companies'][$key] = $c->id;
        $this->cache['company_names'][$key] = true;
        $summary['created_companies']++;

        return $c->id;
    }

    private function company(array $v, array $opts, bool $allowDup, array &$seen, array &$summary): string
    {
        $this->validate($v, [
            'name' => ['required', 'string', 'max:200'], 'website' => ['nullable', 'string', 'max:200'], 'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:200'], 'country' => ['nullable', 'string', 'max:80'], 'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:1000'], 'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $key = mb_strtolower($v['name']);
        $this->cache['company_names'] ??= Company::query()->pluck('name')->mapWithKeys(fn ($n) => [mb_strtolower($n) => true])->all();
        if (! $allowDup && (isset($this->cache['company_names'][$key]) || isset($seen['c'][$key]))) {
            return 'dup';
        }
        $seen['c'][$key] = true;

        $owner = $this->ownerId($v, $summary);
        $c = Company::create([
            'name' => $v['name'], 'website' => $v['website'] ?? null ?: null, 'phone' => $v['phone'] ?? null ?: null, 'email' => $v['email'] ?? null ?: null,
            'country' => $v['country'] ?? null ?: null, 'city' => $v['city'] ?? null ?: null, 'address' => $v['address'] ?? null ?: null, 'notes' => $v['notes'] ?? null ?: null,
            'category_id' => $this->option(CrmOption::TYPE_COMPANY_CATEGORY, $v['category'] ?? '', $summary),
            'sector_id' => $this->option(CrmOption::TYPE_SECTOR, $v['sector'] ?? '', $summary),
            'owner_membership_id' => $owner, 'created_by_membership_id' => $this->access->membershipId(), 'labels' => $this->labels($v),
        ]);
        $this->cache['company_names'][$key] = true;
        $this->cache['companies'][$key] = $c->id;

        return 'ok';
    }

    private function personDuplicate(string $table, array $v, array &$seen, string $cacheKey): bool
    {
        $model = $table === 'contacts' ? Contact::class : Lead::class;
        $this->cache[$cacheKey] ??= (function () use ($model) {
            $emails = [];
            $names = [];
            foreach ($model::query()->get(['first_name', 'last_name', 'email']) as $r) {
                if ($r->email) {
                    $emails[mb_strtolower($r->email)] = true;
                }
                $names[mb_strtolower(trim($r->first_name.' '.$r->last_name))] = true;
            }

            return [$emails, $names];
        })();
        [$emails, $names] = $this->cache[$cacheKey];
        $email = mb_strtolower($v['email'] ?? '');
        $name = mb_strtolower(trim(($v['first_name'] ?? '').' '.($v['last_name'] ?? '')));

        return ($email !== '' && (isset($emails[$email]) || isset($seen[$table.'e'][$email]))) || isset($names[$name]) || isset($seen[$table.'n'][$name]);
    }

    private function contact(array $v, array $opts, bool $allowDup, array &$seen, array &$summary): string
    {
        $this->splitName($v);
        $this->validate($v, [
            'first_name' => ['required', 'string', 'max:100'], 'last_name' => ['nullable', 'string', 'max:100'], 'position' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:200'], 'phone' => ['nullable', 'string', 'max:60'], 'alt_contact' => ['nullable', 'string', 'max:200'],
            'country' => ['nullable', 'string', 'max:80'], 'city' => ['nullable', 'string', 'max:80'], 'address' => ['nullable', 'string', 'max:1000'], 'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        if (! $allowDup && $this->personDuplicate('contacts', $v, $seen, 'contact_dups')) {
            return 'dup';
        }
        $seen['contactsn'][mb_strtolower(trim($v['first_name'].' '.($v['last_name'] ?? '')))] = true;
        if (! empty($v['email'])) {
            $seen['contactse'][mb_strtolower($v['email'])] = true;
        }

        $owner = $this->ownerId($v, $summary);
        Contact::create([
            'first_name' => $v['first_name'], 'last_name' => ($v['last_name'] ?? '') ?: null, 'position' => ($v['position'] ?? '') ?: null,
            'email' => ($v['email'] ?? '') ?: null, 'phone' => ($v['phone'] ?? '') ?: null, 'alt_contact' => ($v['alt_contact'] ?? '') ?: null,
            'country' => ($v['country'] ?? '') ?: null, 'city' => ($v['city'] ?? '') ?: null, 'address' => ($v['address'] ?? '') ?: null, 'notes' => ($v['notes'] ?? '') ?: null,
            'company_id' => $this->companyByName($v['company'] ?? '', (bool) ($opts['create_companies'] ?? false), $owner, $summary),
            'owner_membership_id' => $owner, 'created_by_membership_id' => $this->access->membershipId(), 'labels' => $this->labels($v),
        ]);

        return 'ok';
    }

    private function lead(array $v, bool $allowDup, array &$seen, array &$summary): string
    {
        $this->splitName($v);
        $this->validate($v, [
            'first_name' => ['required', 'string', 'max:100'], 'last_name' => ['nullable', 'string', 'max:100'], 'company_name' => ['nullable', 'string', 'max:200'],
            'email' => ['nullable', 'email', 'max:200'], 'phone' => ['nullable', 'string', 'max:60'], 'interest' => ['nullable', 'string', 'max:200'], 'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $v['last_contact_on'] = $this->date($v['last_contact_on'] ?? '', 'Son iletişim');
        $v['next_follow_up_on'] = $this->date($v['next_follow_up_on'] ?? '', 'Sonraki takip');
        $sourceId = $this->option(CrmOption::TYPE_LEAD_SOURCE, $v['source'] ?? '', $summary);
        $this->requireRules('lead', $v + ['source_id' => $sourceId]);

        if (! $allowDup && $this->personDuplicate('leads', $v, $seen, 'lead_dups')) {
            return 'dup';
        }
        $seen['leadsn'][mb_strtolower(trim($v['first_name'].' '.($v['last_name'] ?? '')))] = true;
        if (! empty($v['email'])) {
            $seen['leadse'][mb_strtolower($v['email'])] = true;
        }

        $statusId = $this->option(CrmOption::TYPE_LEAD_STATUS, $v['status'] ?? '', $summary)
            ?? CrmOption::where('type', CrmOption::TYPE_LEAD_STATUS)->where('is_active', true)->whereNull('flag')->orderBy('position')->value('id');
        Lead::create([
            'first_name' => $v['first_name'], 'last_name' => ($v['last_name'] ?? '') ?: null, 'company_name' => ($v['company_name'] ?? '') ?: null,
            'email' => ($v['email'] ?? '') ?: null, 'phone' => ($v['phone'] ?? '') ?: null, 'interest' => ($v['interest'] ?? '') ?: null, 'notes' => ($v['notes'] ?? '') ?: null,
            'last_contact_on' => $v['last_contact_on'], 'next_follow_up_on' => $v['next_follow_up_on'],
            'source_id' => $sourceId, 'status_id' => $statusId,
            'owner_membership_id' => $this->ownerId($v, $summary), 'created_by_membership_id' => $this->access->membershipId(), 'labels' => $this->labels($v),
        ]);

        return 'ok';
    }

    private function opportunity(array $v, array $opts, bool $allowDup, array &$seen, array &$summary): string
    {
        $this->validate($v, ['name' => ['required', 'string', 'max:200'], 'notes' => ['nullable', 'string', 'max:5000']]);

        $this->cache['pipelines'] ??= Pipeline::with('stages')->orderBy('position')->orderBy('id')->get();
        $pipelines = $this->cache['pipelines'];
        $pipeline = null;
        if (($v['pipeline'] ?? '') !== '') {
            $pipeline = $pipelines->first(fn ($p) => mb_strtolower($p->name) === mb_strtolower($v['pipeline']));
            if (! $pipeline) {
                $this->warn($summary, 'Bulunamayan satış hattı adları için seçilen varsayılan hat kullanıldı.');
            }
        }
        $pipeline ??= $pipelines->firstWhere('id', (int) ($opts['pipeline_id'] ?? 0)) ?? $pipelines->firstWhere('is_default', true) ?? $pipelines->first();
        if (! $pipeline || $pipeline->stages->isEmpty()) {
            throw new RowError('Satış hattı ya da aşama bulunamadı.');
        }

        $stage = null;
        $stageName = mb_strtolower(trim($v['stage'] ?? ''));
        if ($stageName !== '') {
            $stage = $pipeline->stages->first(fn ($s) => mb_strtolower($s->name) === $stageName);
            if (! $stage) {
                $kind = match (self::norm($stageName)) {
                    'closedwon', 'kazanildi', 'kazanc', 'won' => Stage::KIND_WON,
                    'closedlost', 'kaybedildi', 'kayip', 'lost' => Stage::KIND_LOST,
                    default => null,
                };
                $stage = $kind ? $pipeline->stages->firstWhere('kind', $kind) : null;
            }
            if (! $stage) {
                $this->warn($summary, 'Eşleşmeyen aşama adları için hattın ilk aşaması kullanıldı.');
            }
        }
        $stage ??= $pipeline->stages->sortBy('position')->first();

        $attrs = [
            'amount' => $this->amount($v['amount'] ?? ''),
            'currency' => $this->currency($v['currency'] ?? ''),
            'expected_close_date' => $this->date($v['expected_close_date'] ?? '', 'Tahmini kapanış'),
            'probability' => null,
        ];
        $p = trim((string) ($v['probability'] ?? ''));
        if ($p !== '') {
            $p = rtrim($p, '% ');
            if (! ctype_digit($p) || (int) $p > 100) {
                throw new RowError('Olasılık 0-100 arasında bir sayı olmalı.');
            }
            $attrs['probability'] = (int) $p;
        }

        $owner = $this->ownerId($v, $summary);
        $companyId = $this->companyByName($v['company'] ?? '', (bool) ($opts['create_companies'] ?? false), $owner, $summary);

        $contactId = null;
        if (($v['contact'] ?? '') !== '') {
            $this->cache['contacts'] ??= $this->access->scope(Contact::query())->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($c) => [mb_strtolower(trim($c->first_name.' '.$c->last_name)) => $c->id])->all();
            $contactId = $this->cache['contacts'][mb_strtolower($v['contact'])] ?? null;
            if ($contactId === null) {
                $this->warn($summary, 'Sistemde bulunamayan kişi adları boş bırakıldı.');
            }
        }
        $sourceId = $this->option(CrmOption::TYPE_LEAD_SOURCE, $v['source'] ?? '', $summary);

        $this->requireRules('opportunity', $attrs + ['company_id' => $companyId, 'contact_id' => $contactId, 'source_id' => $sourceId, 'notes' => $v['notes'] ?? '']);

        $dupKey = $pipeline->id.'|'.mb_strtolower($v['name']).'|'.($companyId ?? 0);
        $this->cache['opp_dups'] ??= Opportunity::query()->get(['pipeline_id', 'name', 'company_id'])->mapWithKeys(fn ($o) => [$o->pipeline_id.'|'.mb_strtolower($o->name).'|'.($o->company_id ?? 0) => true])->all();
        if (! $allowDup && (isset($this->cache['opp_dups'][$dupKey]) || isset($seen['o'][$dupKey]))) {
            return 'dup';
        }
        $seen['o'][$dupKey] = true;

        Opportunity::create($attrs + [
            'name' => $v['name'], 'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'notes' => ($v['notes'] ?? '') ?: null,
            'company_id' => $companyId, 'contact_id' => $contactId, 'source_id' => $sourceId,
            'owner_membership_id' => $owner, 'created_by_membership_id' => $this->access->membershipId(),
            'closed_at' => $stage->isClosed() ? now() : null,
        ]);

        return 'ok';
    }
}
