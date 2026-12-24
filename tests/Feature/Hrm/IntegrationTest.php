<?php

namespace Tests\Feature\Hrm;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmEmployeeHistory;
use Modules\Hrm\Models\HrmImport;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Models\HrmSetting;
use Tests\TestCase;

/** Modül 15 - Entegrasyon: CSV içe aktarma (eşleştirme, önizleme, tekrar, hata raporu), dışa aktarma, yetki ve A/B izolasyonu. */
class IntegrationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];
    private HrmEmployee $pers;
    private HrmEmployee $other;
    private HrmDepartment $uretim;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 10]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 10]);

        foreach ([$this->a, $this->b] as $org) {
            app(CurrentOrganization::class)->clear();
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'hrm', 'starts_at' => now()->subDay()->toDateString()]);
            app(CurrentOrganization::class)->set($org);
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'izin' => true, 'devam' => true, 'ise_alim' => true, 'performans' => true, 'egitim' => true, 'rapor' => true, 'entegrasyon' => true], 'features' => []]);
        }

        app(CurrentOrganization::class)->clear();

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'ik' => [$this->a, 'member', 'manager'],
            'personel' => [$this->a, 'member', 'staff'],
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => $productRole]);
        }

        $this->as('sahip')->get($this->url('/ik/entegrasyon'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/entegrasyon', 'firmab'))->assertOk();

        $this->inA();
        $this->uretim = HrmDepartment::create(['name' => 'Üretim']);
        $satis = HrmDepartment::create(['name' => 'Satış']);
        $this->pers = HrmEmployee::create(['employee_number' => 'P1', 'first_name' => 'Pınar', 'last_name' => 'Personel', 'membership_id' => $this->m['personel']->id, 'department_id' => $this->uretim->id, 'hire_date' => today()->startOfYear()->toDateString()]);
        $this->other = HrmEmployee::create(['employee_number' => 'P2', 'first_name' => 'Oya', 'last_name' => 'Diğer', 'department_id' => $satis->id, 'hire_date' => '2015-03-01']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function url(string $path, string $sub = 'firmaa'): string
    {
        return "http://{$sub}.".config('platform.domain').$path;
    }

    private function as(string $key)
    {
        return $this->actingAs($this->u[$key], 'web')->withSession([LoginController::SESSION_KEY => $this->m[$key]->organization_id]);
    }

    private function inA(): void
    {
        app(CurrentOrganization::class)->set($this->a);
    }

    private function inB(): void
    {
        app(CurrentOrganization::class)->set($this->b);
    }

    private function features(array $f): void
    {
        $this->inA();
        HrmSetting::firstOrFail()->update(['features' => $f]);
    }


    private function upload(string $content, string $user = 'ik', string $name = 'personel.csv')
    {
        return $this->as($user)->post($this->url('/ik/entegrasyon/ice-aktar'), ['dosya' => UploadedFile::fake()->createWithContent($name, $content)]);
    }

    private function importId(): int
    {
        $this->inA();

        return (int) HrmImport::orderByDesc('id')->value('id');
    }

    private function apply(string $content, array $options = []): int
    {
        $this->upload($content)->assertRedirect();
        $id = $this->importId();
        if ($options) {
            $this->as('ik')->put($this->url("/ik/entegrasyon/ice-aktar/{$id}"), $options + ['eslesme' => 'employee_number', 'mod' => 'create_only'])->assertRedirect();
        }
        $this->as('ik')->post($this->url("/ik/entegrasyon/ice-aktar/{$id}/uygula"))->assertRedirect();

        return $id;
    }

    public function test_yukleme_otomatik_eslestirir_onizler_ve_uygular(): void
    {
        $this->inA();
        HrmDepartment::create(['name' => 'Muhasebe']);
        $csv = "Ad;Soyad;Doğum tarihi;Cinsiyet;E-posta;İşe giriş tarihi;Departman;TC Kimlik No\nAyşe;Yılmaz;15.04.1990;Kadın;ayse@firma.com;01.02.2024;Muhasebe;12345678901\nMehmet;Kaya;1985-07-02;Erkek;;;;\n";

        $this->upload($csv)->assertRedirect();
        $id = $this->importId();

        $page = $this->as('ik')->get($this->url("/ik/entegrasyon/ice-aktar/{$id}"))->assertOk();
        $page->assertSee('2 yeni')->assertSee('Ayşe Yılmaz')->assertSee('Mehmet Kaya');
        $this->inA();
        $this->assertSame(2, HrmEmployee::count(), 'Önizleme kayıt oluşturmamalı: yalnızca 2 mevcut personel olmalı');
        $this->assertNotNull(HrmImport::find($id)->rows);

        $this->as('ik')->post($this->url("/ik/entegrasyon/ice-aktar/{$id}/uygula"))->assertRedirect();

        $this->inA();
        $ayse = HrmEmployee::where('first_name', 'Ayşe')->firstOrFail();
        $this->assertMatchesRegularExpression('/^P\d{5}$/', $ayse->employee_number);
        $this->assertSame('Muhasebe', $ayse->department->name);
        $this->assertSame('kadin', $ayse->gender);
        $this->assertSame('2024-02-01', $ayse->hire_date->toDateString());
        $this->assertSame('12345678901', $ayse->national_id);
        $this->assertSame('erkak', HrmEmployee::where('first_name', 'Mehmet')->value('gender'));
        $this->assertTrue(HrmEmployeeHistory::where('employee_id', $ayse->id)->where('field', 'department')->exists());

        $import = HrmImport::findOrFail($id);
        $this->assertSame('done', $import->status);
        $this->assertNull($import->rows, 'Kişisel veri uygulanınca silinmeli');
        $this->assertSame(2, $import->summary['created']);

        // Aynı dosya tekrar yüklenirse (numara yok, e-posta eşleşmesi) çift kayıt oluşmamalı
        $this->upload($csv)->assertRedirect();
        $id2 = $this->importId();
        $this->as('ik')->put($this->url("/ik/entegrasyon/ice-aktar/{$id2}"), ['eslesme' => 'email', 'mod' => 'create_only', 'sutun' => ['first_name' => 0, 'last_name' => 1, 'email' => 4]])->assertRedirect();
        $this->as('ik')->post($this->url("/ik/entegrasyon/ice-aktar/{$id2}/uygula"))->assertRedirect();
        $this->inA();
        $this->assertSame(1, HrmEmployee::where('first_name', 'Ayşe')->count());
    }

    public function test_hatali_satirlar_atlanir_ve_hata_raporu_indirilir(): void
    {
        $csv = "Ad;Soyad;Doğum tarihi;E-posta;Departman;Cinsiyet\nGeçerli;Kişi;01.01.1990;gecerli@firma.com;;Kadın\n;Adsız;01.01.1990;;;\nBozuk;Tarih;31.31.1990;;;\nBozuk;Posta;;yanlis-posta;;\nYok;Departman;;;Olmayan Bölüm;\nBilinmeyen;Cinsiyet;;;;Marslı\n";
        $id = $this->apply($csv);

        $this->inA();
        $this->assertSame(1, HrmEmployee::where('first_name', 'Geçerli')->count());
        $this->assertSame(0, HrmEmployee::where('first_name', 'Bozuk')->count());
        $import = HrmImport::findOrFail($id);
        $this->assertSame(5, $import->summary['error_count']);

        $report = $this->as('ik')->get($this->url("/ik/entegrasyon/ice-aktar/{$id}/hatalar"))->assertOk()->streamedContent();
        $this->assertStringContainsString('Ad boş olamaz', $report);
        $this->assertStringContainsString('Doğum tarihi geçersiz', $report);
        $this->assertStringContainsString('E-posta geçersiz', $report);
        $this->assertStringContainsString('Departman bulunamadı', $report);
        $this->assertStringContainsString('Cinsiyet tanınmadı', $report);
    }

    public function test_var_olan_kayit_atlanir_ya_da_guncellenir_ve_dosyada_tekrar_hatadir(): void
    {
        $csv = "Personel No;Ad;Soyad;Telefon\nP1;Pınar;Personel;05001112233\nP1;Pınar;Personel;05009998877\nP9;Yeni;Kişi;05000000000\n";

        $id = $this->apply($csv);
        $this->inA();
        $this->assertNull(HrmEmployee::where('employee_number', 'P1')->value('phone'), 'create_only: var olan kayıt değişmemeli');
        $this->assertTrue(HrmEmployee::where('employee_number', 'P9')->exists());
        $summary = HrmImport::findOrFail($id)->summary;
        $this->assertSame(1, $summary['created']);
        $this->assertSame(1, $summary['error_count'], 'Dosyada tekrar eden satır hata olmalı');

        $this->apply("Personel No;Ad;Soyad;Telefon\nP1;Pınar;Personel;05001112233\n", ['sutun' => ['employee_number' => 0, 'first_name' => 1, 'last_name' => 2, 'phone' => 3], 'mod' => 'upsert']);
        $this->inA();
        $this->assertSame('05001112233', HrmEmployee::where('employee_number', 'P1')->value('phone'));
        $this->assertSame(1, HrmEmployee::where('employee_number', 'P1')->count());
    }

    public function test_guncellemede_departman_degisimi_gecmise_yazilir(): void
    {
        $this->inA();
        $muh = HrmDepartment::create(['name' => 'Muhasebe']);
        $this->apply("Personel No;Departman\nP2;Muhasebe\n", ['sutun' => ['employee_number' => 0, 'department' => 1], 'mod' => 'upsert']);

        $this->inA();
        $this->assertSame($muh->id, $this->other->fresh()->department_id);
        $h = HrmEmployeeHistory::where('employee_id', $this->other->id)->where('field', 'department')->firstOrFail();
        $this->assertSame('Satış', $h->from_label);
        $this->assertSame('Muhasebe', $h->to_label);
    }

    public function test_windows_1254_ve_virgullu_dosya_okunur(): void
    {
        $csv = mb_convert_encoding("Ad,Soyad\nŞükrü,Çağlar\n", 'Windows-1254', 'UTF-8');
        $this->apply($csv);
        $this->inA();
        $this->assertTrue(HrmEmployee::where('first_name', 'Şükrü')->where('last_name', 'Çağlar')->exists());
    }

    public function test_yetki_ozellik_ve_dosya_dogrulamasi(): void
    {
        $this->as('personel')->get($this->url('/ik/entegrasyon'))->assertForbidden();
        $this->as('personel')->get($this->url('/ik/entegrasyon/disa-aktar'))->assertForbidden();
        $this->upload("Ad;Soyad\nA;B\n", 'personel')->assertForbidden();

        $this->as('ik')->post($this->url('/ik/entegrasyon/ice-aktar'), ['dosya' => UploadedFile::fake()->createWithContent('x.exe', 'MZ')])->assertSessionHasErrors('dosya');
        $this->as('ik')->post($this->url('/ik/entegrasyon/ice-aktar'), ['dosya' => UploadedFile::fake()->createWithContent('bos.csv', "Ad;Soyad\n")])->assertSessionHasErrors('dosya');

        $this->features(['entegrasyon.ice_aktar' => false]);
        $this->as('ik')->get($this->url('/ik/entegrasyon/sablon'))->assertNotFound();
        $this->features(['entegrasyon.disa_aktar' => false]);
        $this->as('ik')->get($this->url('/ik/entegrasyon/disa-aktar'))->assertNotFound();

        $this->features([]);
        $this->inA();
        HrmSetting::firstOrFail()->update(['modules' => ['personel' => true, 'entegrasyon' => false]]);
        $this->as('sahip')->get($this->url('/ik/entegrasyon'))->assertNotFound();
    }

    public function test_vazgecince_dosya_silinir_ve_uygulanan_tekrar_uygulanamaz(): void
    {
        $this->upload("Ad;Soyad\nGeçici;Kişi\n")->assertRedirect();
        $id = $this->importId();
        $this->as('ik')->delete($this->url("/ik/entegrasyon/ice-aktar/{$id}"))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmImport::find($id)->rows);
        $this->as('ik')->post($this->url("/ik/entegrasyon/ice-aktar/{$id}/uygula"))->assertNotFound();
        $this->as('ik')->get($this->url("/ik/entegrasyon/ice-aktar/{$id}"))->assertNotFound();
        $this->assertFalse(HrmEmployee::where('first_name', 'Geçici')->exists());

        $done = $this->apply("Ad;Soyad\nBir;Kez\n");
        $this->as('ik')->post($this->url("/ik/entegrasyon/ice-aktar/{$done}/uygula"))->assertNotFound();
        $this->inA();
        $this->assertSame(1, HrmEmployee::where('first_name', 'Bir')->count());
    }

    public function test_disa_aktarma_kimlik_ve_formul_koruması(): void
    {
        $this->inA();
        HrmEmployee::create(['employee_number' => 'P7', 'first_name' => '=HYPERLINK("x")', 'last_name' => 'Zararlı', 'national_id' => '98765432109', 'email' => 'z@firma.com']);

        $csv = $this->as('ik')->get($this->url('/ik/entegrasyon/disa-aktar/personel'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Pınar', $csv);
        $this->assertStringContainsString('z@firma.com', $csv);
        $this->assertStringNotContainsString('98765432109', $csv, 'Kimlik numarası dışa aktarılmamalı');
        $this->assertStringNotContainsString(';=HYPERLINK', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);

        $aktif = $this->as('ik')->get($this->url('/ik/entegrasyon/disa-aktar/personel?durum=ayrildi'))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Pınar', $aktif);
    }

    public function test_izin_departman_ve_pozisyon_listeleri(): void
    {
        $this->inA();
        $type = HrmLeaveType::create(['name' => 'Yıllık Test', 'accrual' => 'fixed', 'annual_days' => 14, 'is_paid' => true, 'is_active' => true]);
        $year = now()->year;
        HrmLeaveRequest::create(['employee_id' => $this->pers->id, 'leave_type_id' => $type->id, 'start_date' => "{$year}-03-10", 'end_date' => "{$year}-03-12", 'days' => 3, 'status' => 'approved']);
        HrmLeaveRequest::create(['employee_id' => $this->other->id, 'leave_type_id' => $type->id, 'start_date' => ($year - 1).'-03-10', 'end_date' => ($year - 1).'-03-10', 'days' => 1, 'status' => 'approved']);

        $izin = $this->as('ik')->get($this->url('/ik/entegrasyon/disa-aktar/izin'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Pınar Personel;Yıllık Test;10.03.'.$year, str_replace('P1;', '', $izin));
        $this->assertStringContainsString('Onaylandı', $izin);
        $this->assertStringNotContainsString('Oya Diğer', $izin, 'Başka yılın izni gelmemeli');

        $dep = $this->as('ik')->get($this->url('/ik/entegrasyon/disa-aktar/departman'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Üretim;;Evet;1', $dep);
        $this->as('ik')->get($this->url('/ik/entegrasyon/disa-aktar/pozisyon'))->assertOk();
        $this->as('ik')->get($this->url('/ik/entegrasyon/disa-aktar/bilinmeyen'))->assertNotFound();
    }

    public function test_firma_izolasyonu(): void
    {
        $this->inB();
        HrmEmployee::create(['employee_number' => 'B1', 'first_name' => 'Burak', 'last_name' => 'Firma-B']);

        $id = $this->apply("Ad;Soyad\nSadece;FirmaA\n");
        $this->inB();
        $this->assertFalse(HrmEmployee::where('first_name', 'Sadece')->exists());
        $this->assertFalse(HrmImport::whereKey($id)->exists(), 'B firması A’nın içe aktarmasını görmemeli');

        $this->as('bsahip')->get($this->url("/ik/entegrasyon/ice-aktar/{$id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->post($this->url("/ik/entegrasyon/ice-aktar/{$id}/uygula", 'firmab'))->assertNotFound();

        $csvB = $this->as('bsahip')->get($this->url('/ik/entegrasyon/disa-aktar/personel', 'firmab'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Burak', $csvB);
        $this->assertStringNotContainsString('Pınar', $csvB);
        $this->assertStringNotContainsString('Sadece', $csvB);

        $csvA = $this->as('ik')->get($this->url('/ik/entegrasyon/disa-aktar/personel'))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Burak', $csvA);
    }
}
