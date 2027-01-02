<?php

namespace Tests\Feature\Crm;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\Contact;
use Modules\Crm\Models\CrmOption;
use Modules\Crm\Models\Activity;
use Modules\Crm\Models\EmailTemplate;
use Modules\Crm\Models\Lead;
use Modules\Crm\Models\Opportunity;
use Modules\Crm\Models\Pipeline;
use Modules\Crm\Models\Stage;
use Modules\Crm\Models\Task;
use Modules\Crm\Models\FieldRule;
use Modules\Crm\Models\UserPreference;
use Modules\Crm\Notifications\CrmNotification;
use Modules\Crm\Support\CrmDefaults;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** CRM 4B: içe aktarma (CSV/Excel), dışa aktarma ve liste filtreleriyle uyum. */
class CrmImportTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Storage::fake('local');

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 20]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 20]);

        foreach ([$this->a, $this->b] as $org) {
            app(CurrentOrganization::class)->clear();
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'crm', 'starts_at' => now()->subDay()->toDateString()]);
        }
        app(CurrentOrganization::class)->clear();

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'uye' => [$this->a, 'member', 'staff'],
            'uye2' => [$this->a, 'member', 'staff'],
            'gorur' => [$this->a, 'member', 'viewer'],
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'crm', 'role' => $productRole]);
        }
    }

    private function url(string $path, string $sub = 'firmaa'): string
    {
        return "http://{$sub}.".config('platform.domain').$path;
    }

    private function as(string $key)
    {
        return $this->actingAs($this->u[$key], 'web')->withSession([LoginController::SESSION_KEY => $this->m[$key]->organization_id]);
    }

    private function inOrg(Organization $org): void
    {
        app(CurrentOrganization::class)->clear();
        app(CurrentOrganization::class)->set($org);
        CrmDefaults::ensure();
    }

    private function opp(string $name = 'Fırsat 1', string $ownerKey = 'sahip', ?Organization $org = null, string $stageName = 'Görüşme'): Opportunity
    {
        $this->inOrg($org ?? $this->a);
        $stage = Stage::where('name', $stageName)->firstOrFail();

        return Opportunity::create(['name' => $name, 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'owner_membership_id' => $this->m[$ownerKey]->id, 'created_by_membership_id' => $this->m[$ownerKey]->id]);
    }

    private function company(string $name = 'Acme', string $ownerKey = 'sahip', array $extra = []): Company
    {
        $this->inOrg($this->a);

        return Company::create($extra + ['name' => $name, 'owner_membership_id' => $this->m[$ownerKey]->id, 'created_by_membership_id' => $this->m[$ownerKey]->id]);
    }

    private function task(string $title, string $ownerKey = 'sahip', array $extra = []): Task
    {
        $this->inOrg($this->a);

        return Task::create($extra + ['title' => $title, 'status' => 'assigned', 'owner_membership_id' => $this->m[$ownerKey]->id, 'created_by_membership_id' => $this->m[$ownerKey]->id]);
    }

    private function csv(string $content, string $name = 'liste.csv'): \Illuminate\Http\UploadedFile
    {
        return \Illuminate\Http\UploadedFile::fake()->createWithContent($name, $content);
    }

    /** Dosyayı yükler, eşleştirme sayfasını açar ve belirtilen eşleştirmeyle aktarır; sonuç sayfasını döndürür. */
    private function importAs(string $user, string $tur, string $content, ?array $map = null, array $opts = [], string $sub = 'firmaa')
    {
        $up = $this->as($user)->post($this->url('/crm/iceaktar', $sub), ['tur' => $tur, 'dosya' => $this->csv($content)]);
        $up->assertRedirect();
        preg_match('#/eslestir/([0-9a-f-]{36})#', $up->headers->get('Location'), $m);
        $token = $m[1];
        $page = $this->as($user)->get($this->url('/crm/iceaktar/eslestir/'.$token.'?tur='.$tur, $sub))->assertOk()->assertSee('Sütun eşleştirme');
        if ($map === null) {
            return [$token, $page];
        }

        return [$token, $this->as($user)->post($this->url('/crm/iceaktar/eslestir/'.$token, $sub), ['tur' => $tur, 'map' => $map] + $opts)];
    }

    public function test_sablon_ve_sayfa_acilir(): void
    {
        $this->as('uye')->get($this->url('/crm/iceaktar'))->assertOk()->assertSee('Dosyadan kayıt aktar');
        $r = $this->as('uye')->get($this->url('/crm/iceaktar/sablon/contacts'))->assertOk();
        $this->assertStringContainsString('Soyad', $r->getContent());
        $this->as('uye')->get($this->url('/crm/iceaktar/sablon/bilinmeyen'))->assertNotFound();
    }

    public function test_sadece_yazma_yetkisi_olan_iceaktarir(): void
    {
        $this->as('gorur')->get($this->url('/crm/iceaktar'))->assertForbidden();
        $this->as('gorur')->post($this->url('/crm/iceaktar'), ['tur' => 'companies', 'dosya' => $this->csv("Şirket Adı\nX\n")])->assertForbidden();
    }

    public function test_espo_sutun_adlari_otomatik_eslesir(): void
    {
        $imp = app(\Modules\Crm\Support\Importer::class);
        $map = $imp->autoMap('contacts', ['First Name', 'Last Name', 'Account Name', 'Email Address', 'Phone Number', 'Assigned User Name', 'Bilinmeyen']);
        $this->assertSame(['first_name', 'last_name', 'company', 'email', 'phone', 'owner', null], array_values($map));

        $map = $imp->autoMap('opportunities', ['name', 'amount', 'amountCurrency', 'closeDate', 'stage', 'accountName', 'leadSource']);
        $this->assertSame(['name', 'amount', 'currency', 'expected_close_date', 'stage', 'company', 'source'], array_values($map));

        // Hem Ad hem Ad Soyad varsa tek sütun alanı kullanılmaz
        $map = $imp->autoMap('leads', ['Ad', 'Soyad', 'Name']);
        $this->assertSame(['first_name', 'last_name', null], array_values($map));
    }

    public function test_sirket_aktarma_mukerrer_hata_ve_rapor(): void
    {
        $this->company('Acme');
        $csv = "Şirket Adı,E-posta,Şehir\nYeni A,a@a.com,İzmir\nYeni B,yanlis,Ankara\nAcme,x@x.com,Bursa\nYeni A,dup@x.com,Bursa\n";

        [, $res] = $this->importAs('sahip', 'companies', $csv, [0 => 'name', 1 => 'email', 2 => 'city']);
        $res->assertOk()->assertSee('Aktarma sonucu')->assertSee('geçerli bir e-posta adresi')->assertSee('Atlandı (mükerrer)');

        $this->inOrg($this->a);
        $this->assertSame(2, Company::count());
        $this->assertSame('İzmir', Company::where('name', 'Yeni A')->value('city'));
        $this->assertSame($this->m['sahip']->id, Company::where('name', 'Yeni A')->value('owner_membership_id'));

        preg_match('#/crm/iceaktar/rapor/([0-9a-f-]{36})#', $res->getContent(), $m);
        $rapor = $this->as('sahip')->get($this->url('/crm/iceaktar/rapor/'.$m[1]))->assertOk();
        $this->assertStringContainsString('Yeni B', $rapor->getContent());
        $this->assertStringContainsString('Hata', $rapor->getContent());
    }

    public function test_yine_de_ekle_secenegi_mukerrere_izin_verir(): void
    {
        $this->company('Acme');
        [, $res] = $this->importAs('sahip', 'companies', "Şirket Adı\nAcme\n", [0 => 'name'], ['dup' => 'add']);
        $res->assertOk();
        $this->inOrg($this->a);
        $this->assertSame(2, Company::where('name', 'Acme')->count());
    }

    public function test_zorunlu_alan_eslestirilmezse_hata(): void
    {
        [$token] = $this->importAs('sahip', 'companies', "Şehir\nİzmir\n");
        $this->as('sahip')->from($this->url('/crm/iceaktar/eslestir/'.$token.'?tur=companies'))
            ->post($this->url('/crm/iceaktar/eslestir/'.$token), ['tur' => 'companies', 'map' => [0 => 'city']])
            ->assertSessionHasErrors('map');
        $this->inOrg($this->a);
        $this->assertSame(0, Company::count());

        // Aynı alan iki sütuna eşlenemez
        [$token] = $this->importAs('sahip', 'companies', "A,B\nx,y\n");
        $this->as('sahip')->post($this->url('/crm/iceaktar/eslestir/'.$token), ['tur' => 'companies', 'map' => [0 => 'name', 1 => 'name']])->assertSessionHasErrors('map');
    }

    public function test_kisi_aktarma_ad_soyad_bolunur_ve_sirket_baglanir(): void
    {
        $this->company('Var Olan');
        $csv = "Ad Soyad,Şirket,E-posta\nAyşe Nur Yılmaz,Var Olan,ayse@x.com\nMehmet Kaya,Bilinmeyen Ltd,m@x.com\n";

        [, $res] = $this->importAs('sahip', 'contacts', $csv, [0 => 'full_name', 1 => 'company', 2 => 'email']);
        $res->assertOk()->assertSee('Sistemde bulunamayan şirket');

        $this->inOrg($this->a);
        $ayse = Contact::where('email', 'ayse@x.com')->firstOrFail();
        $this->assertSame('Ayşe Nur', $ayse->first_name);
        $this->assertSame('Yılmaz', $ayse->last_name);
        $this->assertSame('Var Olan', $ayse->company?->name);
        $this->assertNull(Contact::where('email', 'm@x.com')->value('company_id'));
        $this->assertSame(0, Company::where('name', 'Bilinmeyen Ltd')->count());

        // Aynı dosya tekrar yüklenirse mükerrer sayılır
        [, $res] = $this->importAs('sahip', 'contacts', $csv, [0 => 'full_name', 1 => 'company', 2 => 'email']);
        $res->assertOk();
        $this->inOrg($this->a);
        $this->assertSame(2, Contact::count());

        // Şirket oluşturma seçeneği
        [, $res] = $this->importAs('sahip', 'contacts', "Ad,Soyad,Şirket\nCan,Demir,Yeni Firma\n", [0 => 'first_name', 1 => 'last_name', 2 => 'company'], ['create_companies' => '1']);
        $res->assertOk();
        $this->inOrg($this->a);
        $this->assertSame('Yeni Firma', Contact::where('first_name', 'Can')->firstOrFail()->company?->name);
    }

    public function test_potansiyel_aktarma_tarih_zorunlu_alan_ve_liste_degerleri(): void
    {
        $this->inOrg($this->a);
        FieldRule::create(['entity' => 'lead', 'field' => 'phone', 'required' => true, 'hidden' => false]);
        $csv = "Ad,Soyad,Telefon,Son İletişim,Kaynak,Durum\nAli,Veli,0555,02.01.2027,Telesatış,Yeni\nAyşe,Kaya,,03.01.2027,Web sitesi,Yeni\nCan,Er,0532,31.31.2027,Web sitesi,Yeni\n";

        [, $res] = $this->importAs('sahip', 'leads', $csv, [0 => 'first_name', 1 => 'last_name', 2 => 'phone', 3 => 'last_contact_on', 4 => 'source', 5 => 'status']);
        $res->assertOk()->assertSee('Telefon alanı zorunludur')->assertSee('tarihi anlaşılamadı');

        $this->inOrg($this->a);
        $this->assertSame(1, Lead::count());
        $lead = Lead::firstOrFail();
        $this->assertSame('2027-01-02', $lead->last_contact_on->format('Y-m-d'));
        $this->assertSame('Telesatış', $lead->source?->name);
        $this->assertSame('Yeni', $lead->status?->name);
        $this->assertSame(1, CrmOption::where('type', CrmOption::TYPE_LEAD_SOURCE)->where('name', 'Telesatış')->count());
    }

    public function test_cevrildi_durumu_aktarmayla_atanmaz(): void
    {
        [, $res] = $this->importAs('sahip', 'leads', "Ad,Durum\nAli,Çevrildi\n", [0 => 'first_name', 1 => 'status']);
        $res->assertOk();
        $this->inOrg($this->a);
        $this->assertSame('Yeni', Lead::firstOrFail()->status?->name);
    }

    public function test_firsat_aktarma_tutar_para_birimi_ve_asama(): void
    {
        $this->company('Acme');
        $csv = "Fırsat Adı,Tutar,Para Birimi,Aşama,Şirket,Olasılık\nBüyük iş,\"1.250,50\",TL,Closed Won,Acme,80%\nKüçük iş,abc,TRY,,Acme,\nOrta iş,500,USD,Bilinmeyen Aşama,Acme,\n";

        [, $res] = $this->importAs('sahip', 'opportunities', $csv, [0 => 'name', 1 => 'amount', 2 => 'currency', 3 => 'stage', 4 => 'company', 5 => 'probability']);
        $res->assertOk()->assertSee('Tutar geçersiz')->assertSee('Eşleşmeyen aşama');

        $this->inOrg($this->a);
        $this->assertSame(2, Opportunity::count());
        $big = Opportunity::where('name', 'Büyük iş')->firstOrFail();
        $this->assertSame('1250.50', (string) $big->amount);
        $this->assertSame('TRY', $big->currency);
        $this->assertSame(80, (int) $big->probability);
        $this->assertSame('won', $big->stage->kind);
        $this->assertNotNull($big->closed_at);
        $this->assertNotNull($big->company_id);

        $mid = Opportunity::where('name', 'Orta iş')->firstOrFail();
        $this->assertSame('USD', $mid->currency);
        $this->assertSame('open', $mid->stage->kind);
        $this->assertNull($mid->closed_at);
    }

    public function test_yonetici_olmayan_kayitlari_kendine_atar(): void
    {
        $csv = "Şirket Adı,Sorumlu\nUye Firma,Sahip Kişi\n";
        [, $res] = $this->importAs('uye', 'companies', $csv, [0 => 'name', 1 => 'owner']);
        $res->assertOk();
        $this->inOrg($this->a);
        $this->assertSame($this->m['uye']->id, Company::where('name', 'Uye Firma')->value('owner_membership_id'));

        // Yönetici sorumluyu e-posta ya da adıyla eşler
        [, $res] = $this->importAs('sahip', 'companies', "Şirket Adı,Sorumlu\nSahip Firma,uye@test.com\nBaska Firma,Kimse\n", [0 => 'name', 1 => 'owner']);
        $res->assertOk()->assertSee('Sorumlusu bulunamayan');
        $this->inOrg($this->a);
        $this->assertSame($this->m['uye']->id, Company::where('name', 'Sahip Firma')->value('owner_membership_id'));
        $this->assertSame($this->m['sahip']->id, Company::where('name', 'Baska Firma')->value('owner_membership_id'));
    }

    public function test_gecersiz_dosyalar_reddedilir(): void
    {
        $this->as('sahip')->post($this->url('/crm/iceaktar'), ['tur' => 'companies', 'dosya' => \Illuminate\Http\UploadedFile::fake()->createWithContent('a.pdf', '%PDF')])->assertSessionHasErrors('dosya');
        $this->as('sahip')->post($this->url('/crm/iceaktar'), ['tur' => 'companies', 'dosya' => $this->csv("Sadece başlık\n")])->assertSessionHasErrors('dosya');
        $this->as('sahip')->post($this->url('/crm/iceaktar'), ['tur' => 'bilinmeyen', 'dosya' => $this->csv("A\nB\n")])->assertSessionHasErrors('tur');
    }

    public function test_yuklenen_dosya_baska_firmadan_acilamaz(): void
    {
        [$token] = $this->importAs('sahip', 'companies', "Şirket Adı\nX\n");
        $this->as('bsahip')->get($this->url('/crm/iceaktar/eslestir/'.$token.'?tur=companies', 'firmab'))->assertNotFound();
        $this->as('bsahip')->post($this->url('/crm/iceaktar/eslestir/'.$token, 'firmab'), ['tur' => 'companies', 'map' => [0 => 'name']])->assertNotFound();
        $this->as('sahip')->get($this->url('/crm/iceaktar/eslestir/bozuk?tur=companies'))->assertNotFound();
    }

    public function test_disa_aktarma_filtreye_ve_yetkiye_uyar(): void
    {
        $this->company('Acme');
        $this->company('Beta');
        $this->company('UyeFirma', 'uye');
        $this->company('=SUM(1)');

        $r = $this->as('sahip')->get($this->url('/crm/sirketler/disa-aktar?q=Acme'))->assertOk();
        $this->assertStringContainsString('text/csv', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('Acme', $r->getContent());
        $this->assertStringNotContainsString('Beta', $r->getContent());

        // Yönetici olmayan yalnızca görebildiğini alır
        $r = $this->as('uye')->get($this->url('/crm/sirketler/disa-aktar'))->assertOk();
        $this->assertStringContainsString('UyeFirma', $r->getContent());
        $this->assertStringNotContainsString('Acme', $r->getContent());

        // Formül olarak çalışabilecek hücreler etkisizleştirilir
        $r = $this->as('sahip')->get($this->url('/crm/sirketler/disa-aktar?q=SUM'))->assertOk();
        $this->assertStringContainsString("'=SUM(1)", $r->getContent());

        // Başka firmanın kaydı çıkmaz
        $this->as('bsahip')->get($this->url('/crm/sirketler/disa-aktar', 'firmab'))->assertOk();
        $this->assertStringNotContainsString('Acme', $this->as('bsahip')->get($this->url('/crm/sirketler/disa-aktar', 'firmab'))->getContent());
    }

    public function test_dort_liste_de_disa_aktarilir(): void
    {
        $this->company('Acme');
        $this->opp('Teklif 1');
        foreach (['kisiler', 'potansiyeller', 'firsatlar'] as $path) {
            $this->as('sahip')->get($this->url('/crm/'.$path.'/disa-aktar'))->assertOk();
        }
        $r = $this->as('sahip')->get($this->url('/crm/firsatlar/disa-aktar'))->assertOk();
        $this->assertStringContainsString('Teklif 1', $r->getContent());
        $this->as('gorur')->get($this->url('/crm/sirketler/disa-aktar'))->assertOk();
    }

    public function test_excel_dosyasi_yazilir_okunur_ve_ice_aktarilir(): void
    {
        $this->company('Excel Ltd', 'sahip', ['city' => 'İzmir']);
        $r = $this->as('sahip')->get($this->url('/crm/sirketler/disa-aktar?bicim=xlsx'))->assertOk();
        $path = $r->baseResponse->getFile()->getPathname();
        $rows = \Modules\Crm\Support\Spreadsheet::readXlsx($path);
        $this->assertSame('Şirket Adı', $rows[0][0]);
        $this->assertSame('Excel Ltd', $rows[1][0]);
        $this->assertContains('İzmir', $rows[1]);

        $up = $this->as('sahip')->post($this->url('/crm/iceaktar'), ['tur' => 'companies', 'dosya' => \Illuminate\Http\UploadedFile::fake()->createWithContent('liste.xlsx', file_get_contents($path))]);
        $up->assertRedirect();
        preg_match('#/eslestir/([0-9a-f-]{36})#', $up->headers->get('Location'), $m);
        $this->as('sahip')->get($this->url('/crm/iceaktar/eslestir/'.$m[1].'?tur=companies'))->assertOk()->assertSee('Excel Ltd');
        $this->as('sahip')->post($this->url('/crm/iceaktar/eslestir/'.$m[1]), ['tur' => 'companies', 'map' => [0 => 'name']])->assertOk()->assertSee('Mükerrer');
        $this->inOrg($this->a);
        $this->assertSame(1, Company::count());
    }

    public function test_csv_okuyucu_kodlama_ve_ayirici(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'csvt');
        file_put_contents($f, iconv('UTF-8', 'Windows-1254', "Ad;Şehir\nAyşe;İzmir\n\nMehmet;\"A;B\"\n"));
        $rows = \Modules\Crm\Support\Spreadsheet::readCsv($f);
        $this->assertSame([['Ad', 'Şehir'], ['Ayşe', 'İzmir'], ['Mehmet', 'A;B']], $rows);

        file_put_contents($f, "a\tb\n1\t2\n");
        $this->assertSame([['a', 'b'], ['1', '2']], \Modules\Crm\Support\Spreadsheet::readCsv($f));
        unlink($f);
    }

    public function test_aktarma_islem_kaydina_yazilir(): void
    {
        $this->importAs('sahip', 'companies', "Şirket Adı\nKayıtlı\n", [0 => 'name'])[1]->assertOk();
        $this->assertTrue(\App\Core\Audit\Models\AuditLog::where('action', 'crm.import')->exists());
        $this->as('sahip')->get($this->url('/crm/sirketler/disa-aktar'))->assertOk();
        $this->assertTrue(\App\Core\Audit\Models\AuditLog::where('action', 'crm.export')->exists());
    }
}
