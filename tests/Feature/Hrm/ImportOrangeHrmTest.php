<?php

namespace Tests\Feature\Hrm;

use App\Core\Organizations\Models\Organization;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Tests\TestCase;

/** OrangeHRM aktarımı: hrm:orangehrm-aktar komutu (tekrar çalıştırma, deneme, ayrılmış personel, numara çakışması, firma izolasyonu). */
class ImportOrangeHrmTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 10]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 10]);

        $this->file = tempnam(sys_get_temp_dir(), 'ohrm').'.json';
        file_put_contents($this->file, json_encode([
            'kaynak' => 'OrangeHRM 5.9',
            'personel' => [
                ['id' => 1, 'numara' => '0001', 'ad' => 'Gökhan', 'soyad' => 'Sürmeli', 'departman' => null, 'departman_pasif' => false, 'ayrildi' => false, 'amir' => null],
                ['id' => 10, 'numara' => '0005', 'ad' => 'Çağla Esra', 'soyad' => 'Gündoğdu', 'departman' => 'Grafik Tasarım', 'departman_pasif' => true, 'ayrildi' => true, 'amir' => 1],
                ['id' => 20, 'numara' => '0005', 'ad' => 'Seher Ezginaz', 'soyad' => 'Ertürk', 'departman' => 'Grafik Tasarım', 'departman_pasif' => true, 'ayrildi' => true, 'amir' => 1],
                ['id' => 155, 'numara' => '00119', 'ad' => 'Fatma', 'soyad' => 'Yıldız', 'departman' => 'Yazılım ve Teknoloji', 'departman_pasif' => false, 'ayrildi' => false, 'amir' => 1],
                ['id' => 30, 'numara' => '0050', 'ad' => 'Eski', 'soyad' => 'Kişi', 'departman' => 'Yazılım ve Teknoloji', 'departman_pasif' => false, 'ayrildi' => true, 'amir' => 1],
            ],
            'izin' => [
                ['id' => 1, 'personel' => 155, 'tur' => 'Hastalık', 'baslangic' => '2026-12-21', 'bitis' => '2026-12-21', 'kisim' => 'full', 'saat_bas' => null, 'saat_bit' => null, 'gun' => 1],
                ['id' => 2, 'personel' => 10, 'tur' => 'Eğitim / Okul', 'baslangic' => '2026-07-13', 'bitis' => '2026-07-13', 'kisim' => 'hours', 'saat_bas' => '11:00', 'saat_bit' => '18:00', 'gun' => 0.875],
                ['id' => 3, 'personel' => 20, 'tur' => 'Seyahat', 'baslangic' => '2026-08-01', 'bitis' => '2026-08-08', 'kisim' => 'full', 'saat_bas' => null, 'saat_bit' => null, 'gun' => 6],
                ['id' => 4, 'personel' => 30, 'tur' => 'Hastalık', 'baslangic' => '2026-09-02', 'bitis' => '2026-09-02', 'kisim' => 'afternoon', 'saat_bas' => null, 'saat_bit' => null, 'gun' => 0.5],
            ],
        ], JSON_UNESCAPED_UNICODE));
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function run_import(string $sub = 'firmaa', array $options = []): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('hrm:orangehrm-aktar', array_merge(['firma' => $sub, 'dosya' => $this->file], $options));
    }

    private function in(Organization $org): void
    {
        app(CurrentOrganization::class)->set($org);
    }

    public function test_personel_departman_tur_ve_izinler_aktarilir(): void
    {
        $this->run_import()->assertExitCode(0);

        $this->in($this->a);
        $this->assertSame(5, HrmEmployee::count());

        $fatma = HrmEmployee::where('employee_number', '00119')->firstOrFail();
        $this->assertSame('active', $fatma->status);
        $this->assertSame('Yazılım ve Teknoloji', HrmDepartment::find($fatma->department_id)->name);
        $this->assertSame('Gökhan Sürmeli', $fatma->manager->fullName());

        // Ayrılmış personel silinmeden "ayrıldı" olarak durur, tarih uydurulmaz
        $eski = HrmEmployee::where('employee_number', '0050')->firstOrFail();
        $this->assertSame('left', $eski->status);
        $this->assertNull($eski->left_at);
        $this->assertNull($eski->archived_at);

        // Etkin ekip etkin, yalnızca silinmiş pozisyondan gelen pasif
        $this->assertTrue((bool) HrmDepartment::where('name', 'Yazılım ve Teknoloji')->value('is_active'));
        $this->assertFalse((bool) HrmDepartment::where('name', 'Grafik Tasarım')->value('is_active'));

        // Türler sınırsız ve ücretli
        foreach (['Hastalık', 'Eğitim / Okul', 'Seyahat'] as $name) {
            $t = HrmLeaveType::where('name', $name)->firstOrFail();
            $this->assertSame('unlimited', $t->accrual);
            $this->assertFalse($t->isLimited());
        }

        // İzinler onaylı, saatli kayıt saatiyle ve kesirli günüyle
        $this->assertSame(4, HrmLeaveRequest::count());
        $this->assertSame(4, HrmLeaveRequest::where('status', 'approved')->count());
        $saatli = HrmLeaveRequest::where('start_date', '2026-07-13')->firstOrFail();
        $this->assertSame('11:00-18:00', $saatli->timeRange());
        $this->assertSame(0.88, $saatli->days);
        $this->assertSame('afternoon', HrmLeaveRequest::where('start_date', '2026-09-02')->firstOrFail()->day_part);
        $this->assertSame(6.0, HrmLeaveRequest::where('start_date', '2026-08-01')->firstOrFail()->days);   // kaynaktaki gün sayısı aynen
        $this->assertNull(HrmLeaveRequest::first()->reason);   // sebep metinleri aktarılmaz
    }

    public function test_ayni_personel_numarasi_olan_ikinci_kisi_yeni_numara_alir(): void
    {
        $this->run_import()->assertExitCode(0);

        $this->in($this->a);
        $this->assertSame('0005', HrmEmployee::where('first_name', 'Çağla Esra')->value('employee_number'));      // kaynakta önce gelen numarayı korur
        $this->assertSame('0005-2', HrmEmployee::where('first_name', 'Seher Ezginaz')->value('employee_number'));
        $this->assertSame(5, HrmEmployee::distinct()->count('employee_number'));
    }

    public function test_tekrar_calistirinca_cift_kayit_olusmaz(): void
    {
        $this->run_import()->assertExitCode(0);
        $this->run_import()->assertExitCode(0);

        $this->in($this->a);
        $this->assertSame(5, HrmEmployee::count());
        $this->assertSame(4, HrmLeaveRequest::count());
        $this->assertSame(2, HrmDepartment::count());   // Grafik Tasarım ve Yazılım ve Teknoloji
    }

    public function test_deneme_modu_hicbir_sey_kaydetmez(): void
    {
        $this->run_import('firmaa', ['--deneme' => true])->assertExitCode(0);

        $this->in($this->a);
        $this->assertSame(0, HrmEmployee::count());
        $this->assertSame(0, HrmLeaveRequest::count());
        $this->assertSame(0, HrmLeaveType::count());
        $this->assertSame(0, HrmDepartment::count());
    }

    public function test_olmayan_firma_ve_bozuk_dosya_hata_verir(): void
    {
        $this->run_import('yok')->assertExitCode(1);

        file_put_contents($this->file, '{"x":1}');
        $this->run_import()->assertExitCode(1);

        $this->artisan('hrm:orangehrm-aktar', ['firma' => 'firmaa', 'dosya' => '/yok/dosya.json'])->assertExitCode(1);
    }

    public function test_aktarim_yalnizca_secilen_firmaya_yazilir_ve_ayni_numara_iki_firmada_olabilir(): void
    {
        $this->run_import('firmaa')->assertExitCode(0);

        $this->in($this->b);
        $this->assertSame(0, HrmEmployee::count());
        $this->assertSame(0, HrmLeaveRequest::count());
        $this->assertSame(0, HrmDepartment::count());

        // B firmasına da aynı dosya yüklenebilir; numaralar firma içinde benzersizdir, firmalar arası çakışmaz
        app(CurrentOrganization::class)->clear();   // komut, önceden kurulu firma bağlamını geri kurar; test kendi bağlamını temiz başlatsın
        $this->run_import('firmab')->assertExitCode(0);

        $this->in($this->b);
        $this->assertSame(5, HrmEmployee::count());
        $this->assertSame(4, HrmLeaveRequest::count());
        $this->assertSame('0005', HrmEmployee::where('first_name', 'Çağla Esra')->value('employee_number'));

        $this->in($this->a);
        $this->assertSame(5, HrmEmployee::count());
        $this->assertSame(4, HrmLeaveRequest::count());
    }
}
