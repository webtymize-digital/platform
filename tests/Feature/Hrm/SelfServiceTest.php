<?php

namespace Tests\Feature\Hrm;

use App\Core\Audit\Models\AuditLog;
use App\Core\Authentication\Http\LoginController;
use App\Core\Files\FileStorage;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmDocument;
use Modules\Hrm\Models\HrmDocumentCategory;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Models\HrmSetting;
use Tests\TestCase;

/** Modül 11 - Self servis: yalnızca kendi kaydı, iletişim bilgisi güncelleme, belgelerim, yönetici ekran ve A/B izolasyonu. */
class SelfServiceTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];
    private array $e = [];
    private HrmDepartment $yazilim;
    private HrmDepartment $satis;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 10]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 10]);

        foreach ([$this->a, $this->b] as $org) {
            app(CurrentOrganization::class)->clear();
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'hrm', 'starts_at' => now()->subDay()->toDateString()]);
            app(CurrentOrganization::class)->set($org);
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'izin' => true, 'belge' => true, 'bildirim' => true, 'self_servis' => true], 'features' => []]);
        }

        app(CurrentOrganization::class)->clear();

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'ayse' => [$this->a, 'member', 'staff'],
            'mehmet' => [$this->a, 'member', 'staff'],
            'mudur' => [$this->a, 'member', 'staff'],     // Yazılım departman yöneticisi
            'hesapsiz' => [$this->a, 'member', 'staff'],  // personel kaydına bağlı değil
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => $productRole]);
        }

        $this->as('sahip')->get($this->url('/ik/self_servis'))->assertOk();   // roller, izin türleri, kategoriler oluşur
        $this->as('bsahip')->get($this->url('/ik/self_servis', 'firmab'))->assertOk();

        $this->inA();
        $this->yazilim = HrmDepartment::create(['name' => 'Yazılım']);
        $this->satis = HrmDepartment::create(['name' => 'Satış']);
        $this->e['ayse'] = HrmEmployee::create(['employee_number' => 'S1', 'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'department_id' => $this->yazilim->id, 'membership_id' => $this->m['ayse']->id, 'phone' => '0555 111', 'hire_date' => '2020-01-10']);
        $this->e['mehmet'] = HrmEmployee::create(['employee_number' => 'S2', 'first_name' => 'Mehmet', 'last_name' => 'Demir', 'department_id' => $this->satis->id, 'membership_id' => $this->m['mehmet']->id]);
        $this->e['mudur'] = HrmEmployee::create(['employee_number' => 'S3', 'first_name' => 'Müdür', 'last_name' => 'Bey', 'department_id' => $this->yazilim->id, 'membership_id' => $this->m['mudur']->id]);
        $this->yazilim->update(['manager_id' => $this->e['mudur']->id]);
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

    private function doc(int $employeeId, string $category, string $title): HrmDocument
    {
        $stored = app(FileStorage::class)->store(UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'));

        return HrmDocument::create(['employee_id' => $employeeId, 'category_id' => (int) HrmDocumentCategory::where('name', $category)->value('id'), 'title' => $title, 'file_id' => $stored->id]);
    }

    private function setFeature(string $key, bool $on): void
    {
        $this->inA();
        $row = HrmSetting::first();
        $row->update(['features' => array_merge($row->features ?? [], [$key => $on])]);
    }

    public function test_hesabi_personele_bagli_olmayan_bilgi_mesaji_gorur(): void
    {
        $this->as('hesapsiz')->get($this->url('/ik/self_servis'))->assertOk()->assertSee('bağlı değil');
    }

    public function test_calisan_yalniz_kendi_bilgilerini_gorur(): void
    {
        $this->as('ayse')->get($this->url('/ik/self_servis'))->assertOk()->assertSee('Ayşe Yılmaz')->assertSee('0555 111')->assertSee('Yazılım')
            ->assertDontSee('Mehmet Demir')->assertDontSee('Müdür Bey');
    }

    public function test_calisan_personel_ucret_ve_organizasyon_modullerine_giremez(): void
    {
        $this->as('ayse')->get($this->url('/ik/personel'))->assertForbidden();
        $this->as('ayse')->get($this->url('/ik/ucret'))->assertNotFound();   // modül kapalı
        $this->as('ayse')->get($this->url('/ik/belge'))->assertForbidden();
    }

    public function test_izin_bakiyesi_ve_gecmisi_gorunur(): void
    {
        $this->inA();
        $type = HrmLeaveType::where('name', 'Ücretsiz izin')->firstOrFail();
        HrmLeaveRequest::create(['employee_id' => $this->e['ayse']->id, 'leave_type_id' => $type->id, 'start_date' => '2026-03-02', 'end_date' => '2026-03-02', 'days' => 1, 'status' => 'approved']);
        HrmLeaveRequest::create(['employee_id' => $this->e['mehmet']->id, 'leave_type_id' => $type->id, 'start_date' => '2026-05-04', 'end_date' => '2026-05-04', 'days' => 1, 'status' => 'approved']);

        $page = $this->as('ayse')->get($this->url('/ik/self_servis'))->assertOk()->assertSee('İzin bakiyem')->assertSee('Yıllık izin')->assertSee('02.03.2026');
        $page->assertDontSee('04.05.2026');
    }

    public function test_belgelerim_yalniz_kendi_ve_hassas_olmayanlar_indirilir(): void
    {
        $this->inA();
        $mine = $this->doc($this->e['ayse']->id, 'Diğer', 'Benim evrakım');
        $secret = $this->doc($this->e['ayse']->id, 'Kimlik belgesi', 'Kimlik kopyam');
        $others = $this->doc($this->e['mehmet']->id, 'Diğer', 'Mehmetin evrakı');

        $this->as('ayse')->get($this->url('/ik/self_servis'))->assertSee('Benim evrakım')->assertDontSee('Kimlik kopyam')->assertDontSee('Mehmetin evrakı');
        $this->as('ayse')->get($this->url("/ik/self_servis/belge/{$mine->id}/indir"))->assertOk();
        $this->as('ayse')->get($this->url("/ik/self_servis/belge/{$secret->id}/indir"))->assertNotFound();
        $this->as('ayse')->get($this->url("/ik/self_servis/belge/{$others->id}/indir"))->assertNotFound();
    }

    public function test_iletisim_bilgisi_guncellenir_is_alanlari_degismez_kayda_veri_yazilmaz(): void
    {
        $this->as('ayse')->put($this->url('/ik/self_servis/bilgilerim'), [
            'phone' => '0532 999 88 77', 'address' => 'Yeni adres 5', 'emergency_name' => 'Anne', 'emergency_phone' => '0533 000',
            // yetkisiz alanlar yok sayılmalı
            'first_name' => 'Hacker', 'department_id' => $this->satis->id, 'hire_date' => '1999-01-01', 'national_id' => '123', 'manager_id' => $this->e['mehmet']->id,
        ])->assertRedirect();

        $this->inA();
        $e = $this->e['ayse']->fresh();
        $this->assertSame('0532 999 88 77', $e->phone);
        $this->assertSame('Yeni adres 5', $e->address);
        $this->assertSame('Anne', $e->emergency_name);
        $this->assertSame('Ayşe', $e->first_name);
        $this->assertSame($this->yazilim->id, $e->department_id);
        $this->assertSame('2020-01-10', $e->hire_date->toDateString());
        $this->assertNull($e->manager_id);

        $log = AuditLog::where('action', 'hrm.employee_changed')->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('0532', json_encode($log->details).$log->description);
    }

    public function test_bilgi_guncelleme_kapaliyken_404(): void
    {
        $this->setFeature('self_servis.bilgi_guncelleme', false);
        $this->as('ayse')->get($this->url('/ik/self_servis/bilgilerim'))->assertNotFound();
        $this->as('ayse')->put($this->url('/ik/self_servis/bilgilerim'), ['phone' => '1'])->assertNotFound();
        $this->inA();
        $this->assertSame('0555 111', $this->e['ayse']->fresh()->phone);
    }

    public function test_baskasinin_adina_guncelleme_yapilamaz_hesapsiz_kullanici_404(): void
    {
        $this->as('hesapsiz')->get($this->url('/ik/self_servis/bilgilerim'))->assertNotFound();
        $this->as('hesapsiz')->put($this->url('/ik/self_servis/bilgilerim'), ['phone' => '1', 'employee_id' => $this->e['ayse']->id])->assertNotFound();
        $this->inA();
        $this->assertSame('0555 111', $this->e['ayse']->fresh()->phone);
    }

    public function test_fotograf_yuklenir_yalniz_kendine_servis_edilir(): void
    {
        $this->as('ayse')->put($this->url('/ik/self_servis/bilgilerim'), ['photo' => UploadedFile::fake()->image('p.png', 40, 40)])->assertRedirect();
        $this->inA();
        $this->assertNotNull($this->e['ayse']->fresh()->photo_file_id);

        $this->as('ayse')->get($this->url('/ik/self_servis/fotograf'))->assertOk();
        $this->as('mehmet')->get($this->url('/ik/self_servis/fotograf'))->assertNotFound();   // kendi fotoğrafı yok; başkasınınkine yol yok
    }

    public function test_profil_resmi_adresi_kisiye_ozel_ve_tarayicida_onbelleklenmez(): void
    {
        $this->as('ayse')->put($this->url('/ik/self_servis/bilgilerim'), ['photo' => UploadedFile::fake()->image('p.png', 40, 40)])->assertRedirect();
        $this->inA();
        $fileId = $this->e['ayse']->fresh()->photo_file_id;
        $userId = $this->u['ayse']->id;

        // Adres kişiye ve dosyaya özel: başka kullanıcının önbelleğindeki resim bu adresle eşleşemez
        $this->as('ayse')->get($this->url('/ik/self_servis'))->assertOk()->assertSee("fotograf?v={$userId}-{$fileId}", false);

        $cache = (string) $this->as('ayse')->get($this->url("/ik/self_servis/fotograf?v={$userId}-{$fileId}"))->assertOk()->headers->get('Cache-Control');
        $this->assertStringContainsString('no-cache', $cache);
        $this->assertStringNotContainsString('max-age=300', $cache);

        // Fotoğrafı olmayan kişiye başkasının resmi servis edilmez
        $this->as('mehmet')->get($this->url("/ik/self_servis/fotograf?v={$userId}-{$fileId}"))->assertNotFound();
    }

    public function test_yonetici_ekibini_gorur_diger_departmani_gormez(): void
    {
        $this->inA();
        $type = HrmLeaveType::where('name', 'Ücretsiz izin')->firstOrFail();
        HrmLeaveRequest::create(['employee_id' => $this->e['ayse']->id, 'leave_type_id' => $type->id, 'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(), 'days' => 1, 'status' => 'approved']);

        $this->as('mudur')->get($this->url('/ik/self_servis/ekip'))->assertOk()->assertSee('Ayşe Yılmaz')->assertSee('İzinde')->assertDontSee('Mehmet Demir');
        $this->as('mudur')->get($this->url('/ik/self_servis'))->assertSee('Ekibim');
    }

    public function test_yonetici_olmayan_ekip_ekranini_acamaz(): void
    {
        $this->as('ayse')->get($this->url('/ik/self_servis/ekip'))->assertForbidden();
        $this->as('ayse')->get($this->url('/ik/self_servis'))->assertDontSee('Ekibim');
    }

    public function test_yonetici_ozelligi_kapaliyken_ekip_404(): void
    {
        $this->setFeature('self_servis.yonetici', false);
        $this->as('mudur')->get($this->url('/ik/self_servis/ekip'))->assertNotFound();
    }

    public function test_dogrudan_bagli_personel_de_ekipte_gorunur(): void
    {
        $this->inA();
        HrmEmployee::whereKey($this->e['mehmet']->id)->update(['manager_id' => $this->e['mudur']->id]);
        $this->as('mudur')->get($this->url('/ik/self_servis/ekip'))->assertSee('Mehmet Demir');
    }

    public function test_modul_kapaliyken_404(): void
    {
        $this->inA();
        HrmSetting::first()->update(['modules' => ['personel' => true, 'self_servis' => false]]);
        $this->as('ayse')->get($this->url('/ik/self_servis'))->assertNotFound();
    }

    public function test_firma_b_verisi_a_dan_gorunmez(): void
    {
        $this->inB();
        $be = HrmEmployee::create(['employee_number' => 'B1', 'first_name' => 'Gizli', 'last_name' => 'BPersonel']);
        $bdoc = $this->doc($be->id, 'Diğer', 'B evrakı');

        $this->as('ayse')->get($this->url("/ik/self_servis/belge/{$bdoc->id}/indir"))->assertNotFound();
        $this->as('mudur')->get($this->url('/ik/self_servis/ekip'))->assertOk()->assertDontSee('BPersonel');

        // B kullanıcısı B'de kendi (bağlı olmayan) sayfasını görür; A personelinin verisini görmez
        $this->as('bsahip')->get($this->url('/ik/self_servis', 'firmab'))->assertOk()->assertDontSee('Ayşe Yılmaz');
    }
}
