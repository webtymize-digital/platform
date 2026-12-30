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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Modules\Hrm\Models\HrmApplication;
use Modules\Hrm\Models\HrmCandidate;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmJobPosting;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Models\HrmReview;
use Modules\Hrm\Models\HrmReviewCycle;
use Modules\Hrm\Models\HrmSavedReport;
use Modules\Hrm\Models\HrmSetting;
use Modules\Hrm\Models\HrmTraining;
use Modules\Hrm\Models\HrmTrainingParticipant;
use Modules\Hrm\Notifications\ReportReady;
use Tests\TestCase;

/** Modül 12 - Raporlama: standart raporlar, özel/kayıtlı raporlar, otomatik gönderim, yetki, CSV ve A/B izolasyonu. */
class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];
    private HrmEmployee $pers;
    private HrmEmployee $other;
    private HrmEmployee $left;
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
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'izin' => true, 'devam' => true, 'ise_alim' => true, 'performans' => true, 'egitim' => true, 'rapor' => true], 'features' => []]);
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

        $this->as('sahip')->get($this->url('/ik/rapor'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/rapor', 'firmab'))->assertOk();

        $this->inA();
        $this->uretim = HrmDepartment::create(['name' => 'Üretim']);
        $satis = HrmDepartment::create(['name' => 'Satış']);
        $this->pers = HrmEmployee::create(['employee_number' => 'P1', 'first_name' => 'Pınar', 'last_name' => 'Personel', 'membership_id' => $this->m['personel']->id, 'department_id' => $this->uretim->id, 'hire_date' => today()->startOfYear()->toDateString()]);
        $this->other = HrmEmployee::create(['employee_number' => 'P2', 'first_name' => 'Oya', 'last_name' => 'Diğer', 'department_id' => $satis->id, 'hire_date' => '2015-03-01']);
        $this->left = HrmEmployee::create(['employee_number' => 'P3', 'first_name' => 'Levent', 'last_name' => 'Ayrılan', 'department_id' => $this->uretim->id, 'hire_date' => '2016-03-01', 'status' => 'left', 'left_at' => today()->startOfYear()->toDateString()]);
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

    private function csv(string $alan, string $user = 'ik'): string
    {
        return $this->as($user)->get($this->url("/ik/rapor/disa-aktar?alan={$alan}"))->assertOk()->streamedContent();
    }

    public function test_personel_raporu_sayilari_ve_dagilimi(): void
    {
        $csv = $this->csv('personel');

        $this->assertStringContainsString("Toplam personel;kişi\nToplam;3", $csv);
        $this->assertStringContainsString("Aktif personel;kişi\nToplam;2", $csv);
        $this->assertStringContainsString("İşten ayrılan;kişi\nToplam;1", $csv);
        $this->assertStringContainsString("Yeni işe başlayan;kişi\nToplam;1", $csv);
        $this->assertStringContainsString("Departman dağılımı (aktif);kişi\nSatış;1\nÜretim;1", $csv);

        $this->as('ik')->get($this->url('/ik/rapor?alan=personel'))->assertOk()->assertSee('Departman dağılımı')->assertSee('Üretim');
    }

    public function test_departman_filtresi_raporu_daraltir(): void
    {
        $csv = $this->as('ik')->get($this->url("/ik/rapor/disa-aktar?alan=personel&departman={$this->uretim->id}"))->assertOk()->streamedContent();

        $this->assertStringContainsString("Toplam personel;kişi\nToplam;2", $csv);   // Üretim: Pınar + ayrılan Levent
        $this->assertStringNotContainsString('Satış', $csv);
    }

    public function test_izin_raporu_yalniz_onayli_izinleri_sayar_ve_kalan_izin_tablosu_gelir(): void
    {
        $this->inA();
        $type = HrmLeaveType::create(['name' => 'Test Yıllık', 'accrual' => 'fixed', 'annual_days' => 14, 'is_paid' => true, 'is_active' => true]);
        $start = today()->startOfYear()->toDateString();
        HrmLeaveRequest::create(['employee_id' => $this->pers->id, 'leave_type_id' => $type->id, 'start_date' => $start, 'end_date' => $start, 'days' => 3, 'status' => 'approved']);
        HrmLeaveRequest::create(['employee_id' => $this->other->id, 'leave_type_id' => $type->id, 'start_date' => $start, 'end_date' => $start, 'days' => 5, 'status' => 'pending']);

        $csv = $this->csv('izin');
        $this->assertStringContainsString("Kullanılan izin;gün\nToplam;3", $csv);
        $this->assertStringContainsString("İzin talebi sayısı;talep\nToplam;1", $csv);
        $this->assertStringContainsString("Test Yıllık;3", $csv);
        $this->assertStringContainsString("Personel bazlı izin;gün\nPınar Personel;3", $csv);

        $this->as('ik')->get($this->url('/ik/rapor?alan=izin'))->assertOk()->assertSee('Kalan izinler')->assertSee('Test Yıllık');
    }

    public function test_egitim_performans_ve_ise_alim_raporlari(): void
    {
        $this->inA();
        $t = HrmTraining::create(['title' => 'İSG', 'start_date' => today()->toDateString(), 'duration_hours' => 4, 'trainer_type' => 'internal', 'status' => 'planned']);
        HrmTrainingParticipant::create(['training_id' => $t->id, 'employee_id' => $this->pers->id, 'attendance' => 'attended', 'completed' => true]);
        HrmTrainingParticipant::create(['training_id' => $t->id, 'employee_id' => $this->other->id]);
        $cycle = HrmReviewCycle::create(['name' => 'Dönem', 'start_date' => today()->toDateString(), 'end_date' => today()->addMonth()->toDateString(), 'type' => 'manager', 'status' => 'open']);
        HrmReview::create(['cycle_id' => $cycle->id, 'employee_id' => $this->pers->id, 'reviewer_id' => $this->other->id, 'type' => 'manager', 'status' => 'submitted', 'score' => 80, 'submitted_at' => now()]);
        $posting = HrmJobPosting::create(['title' => 'Tasarımcı', 'status' => 'open', 'openings' => 1, 'posted_at' => today()->toDateString()]);
        $cand = HrmCandidate::create(['first_name' => 'Aday', 'last_name' => 'Kişi', 'email' => 'aday@test.com', 'source' => 'LinkedIn', 'retention_until' => today()->addYear()->toDateString()]);
        HrmApplication::create(['candidate_id' => $cand->id, 'posting_id' => $posting->id, 'stage' => 'basvuru', 'outcome' => 'open', 'applied_at' => today()->toDateString()]);

        $egitim = $this->csv('egitim');
        $this->assertStringContainsString("Atanan katılım;kişi\nToplam;2", $egitim);
        $this->assertStringContainsString("Tamamlanan eğitim süresi;saat\nToplam;4", $egitim);

        $this->assertStringContainsString("Ortalama değerlendirme puanı;puan\nToplam;80", $this->csv('performans', 'sahip'));

        $ise = $this->csv('ise_alim');
        $this->assertStringContainsString("Başvuru sayısı;başvuru\nToplam;1", $ise);
        $this->assertStringContainsString('Tasarımcı;1', $ise);
        $this->assertStringContainsString('LinkedIn;1', $ise);
        $this->assertStringNotContainsString('Aday Kişi', $ise);   // adaya ait kişisel veri raporda yok
    }

    public function test_devam_raporu_calisir(): void
    {
        $this->as('ik')->get($this->url('/ik/rapor?alan=devam'))->assertOk()->assertSee('Fazla mesai');
        $this->assertStringContainsString('çalışma süresi', $this->as('ik')->get($this->url('/ik/rapor/disa-aktar?alan=devam'))->assertOk()->streamedContent());
    }

    public function test_yetkisiz_kullanici_hicbir_raporu_goremez(): void
    {
        $this->as('personel')->get($this->url('/ik/rapor'))->assertForbidden();
        $this->as('personel')->get($this->url('/ik/rapor/disa-aktar?alan=personel'))->assertForbidden();
        $this->as('personel')->get($this->url('/ik/rapor/ozel?kaynak=personel&olcu=active'))->assertForbidden();
        $this->as('personel')->post($this->url('/ik/rapor/ozel'), ['name' => 'X', 'kaynak' => 'personel', 'olcu' => 'active'])->assertForbidden();
    }

    public function test_kapali_modulun_kaynagi_raporda_yer_almaz(): void
    {
        $this->inA();
        HrmSetting::firstOrFail()->update(['modules' => ['personel' => true, 'izin' => false, 'rapor' => true]]);

        $this->as('ik')->get($this->url('/ik/rapor/disa-aktar?alan=izin'))->assertNotFound();
        $this->as('ik')->get($this->url('/ik/rapor/ozel?kaynak=izin&olcu=days'))->assertOk()->assertSee('yetkiniz yok ya da seçim geçersiz');
        $this->as('ik')->get($this->url('/ik/rapor?alan=izin'))->assertOk()->assertDontSee('Kullanılan izin');

        $this->inA();
        HrmSetting::firstOrFail()->update(['modules' => ['personel' => true, 'rapor' => false]]);
        $this->as('ik')->get($this->url('/ik/rapor'))->assertNotFound();
    }

    public function test_csv_hucreleri_formul_enjeksiyonuna_karsi_korunur(): void
    {
        $this->inA();
        HrmDepartment::create(['name' => '=Tehlikeli']);
        HrmEmployee::create(['employee_number' => 'P9', 'first_name' => 'Tuna', 'last_name' => 'Kötü', 'department_id' => HrmDepartment::where('name', '=Tehlikeli')->first()->id]);

        $this->assertStringContainsString("'=Tehlikeli;1", $this->csv('personel'));
    }

    public function test_ozel_rapor_calistirma_dogrulama_kaydetme_silme(): void
    {
        $q = '?kaynak=personel&olcu=active&grup=department&aralik=year';
        $this->as('ik')->get($this->url('/ik/rapor/ozel'.$q))->assertOk()->assertSee('Üretim')->assertSee('Satış');

        // Geçersiz kaynak/ölçü/gruplama birleşimi çalışmaz.
        $this->as('ik')->get($this->url('/ik/rapor/ozel?kaynak=personel&olcu=active&grup=leave_type'))->assertOk()->assertSee('yetkiniz yok ya da seçim geçersiz');
        $this->as('ik')->get($this->url('/ik/rapor/ozel?kaynak=sifre&olcu=x'))->assertOk()->assertSee('yetkiniz yok ya da seçim geçersiz');

        $this->as('ik')->post($this->url('/ik/rapor/ozel'), ['name' => '', 'kaynak' => 'personel', 'olcu' => 'active'])->assertSessionHasErrors('name');
        $this->as('ik')->post($this->url('/ik/rapor/ozel'), ['name' => 'Departman dağılımı', 'kaynak' => 'personel', 'olcu' => 'active', 'grup' => 'department', 'aralik' => 'year', 'departman' => $this->uretim->id])->assertRedirect();
        $this->inA();
        $r = HrmSavedReport::where('name', 'Departman dağılımı')->firstOrFail();
        $this->assertSame($this->uretim->id, $r->department_id);

        $this->as('sahip')->get($this->url("/ik/rapor/kayitli/{$r->id}"))->assertOk()->assertSee('Üretim');
        $saved = $this->as('sahip')->get($this->url("/ik/rapor/kayitli/{$r->id}/disa-aktar"))->assertOk()->streamedContent();
        $this->assertStringContainsString('Üretim;1', $saved);
        $this->assertStringNotContainsString('Satış', $saved);
        $this->as('personel')->get($this->url("/ik/rapor/kayitli/{$r->id}"))->assertForbidden();

        $this->as('ik')->delete($this->url("/ik/rapor/kayitli/{$r->id}"))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmSavedReport::find($r->id));
    }

    public function test_ozel_rapor_ozelligi_kapaliyken_404(): void
    {
        $this->features(['rapor.ozel_rapor' => false]);
        $this->as('ik')->get($this->url('/ik/rapor/ozel'))->assertNotFound();
        $this->as('ik')->post($this->url('/ik/rapor/ozel'), ['name' => 'X', 'kaynak' => 'personel', 'olcu' => 'active'])->assertNotFound();
        $this->as('ik')->get($this->url('/ik/rapor'))->assertOk();   // standart raporlar etkilenmez
    }

    public function test_otomatik_gonderim_ayari_ve_alici_dogrulamasi(): void
    {
        $this->inA();
        $r = HrmSavedReport::create(['name' => 'Haftalık', 'source' => 'personel', 'measure' => 'active', 'group_by' => 'department', 'range_key' => 'year', 'created_by_user_id' => $this->u['ik']->id]);
        $url = $this->url("/ik/rapor/kayitli/{$r->id}/gonderim");

        $this->as('ik')->put($url, ['schedule' => 'weekly', 'recipients' => []])->assertSessionHasErrors('recipients');
        $this->as('ik')->put($url, ['schedule' => 'bozuk'])->assertSessionHasErrors('schedule');
        $this->as('ik')->put($url, ['schedule' => 'weekly', 'recipients' => [$this->u['sahip']->id, $this->u['bsahip']->id, 999999]])->assertRedirect();

        $this->inA();
        // Başka firmanın kullanıcısı ve olmayan kullanıcı alıcı olamaz.
        $this->assertSame([$this->u['sahip']->id], $r->fresh()->recipient_user_ids);

        // Oluşturan olmayan (yönetici olmayan) kişi değiştiremez; sahip (yönetici) değiştirebilir.
        $this->as('personel')->put($url, ['schedule' => 'none'])->assertForbidden();
        $this->as('sahip')->put($url, ['schedule' => 'none'])->assertRedirect();

        $this->features(['rapor.otomatik_gonderim' => false]);
        $this->as('ik')->put($url, ['schedule' => 'weekly', 'recipients' => [$this->u['sahip']->id]])->assertNotFound();
    }

    public function test_rapor_gonder_komutu_zamanlamaya_uyar_ve_gunde_bir_kez_gonderir(): void
    {
        Notification::fake();
        $this->inA();
        $weekly = HrmSavedReport::create(['name' => 'Haftalık', 'source' => 'personel', 'measure' => 'active', 'range_key' => 'year', 'schedule' => 'weekly', 'recipient_user_ids' => [$this->u['ik']->id], 'created_by_user_id' => $this->u['ik']->id]);
        $monthly = HrmSavedReport::create(['name' => 'Aylık', 'source' => 'personel', 'measure' => 'active', 'range_key' => 'year', 'schedule' => 'monthly', 'recipient_user_ids' => [$this->u['sahip']->id], 'created_by_user_id' => $this->u['ik']->id]);

        Carbon::setTestNow('2027-01-06 09:00:00');   // çarşamba: kimse gönderilmez
        $this->artisan('hrm:rapor-gonder')->assertSuccessful();
        Notification::assertNothingSent();

        Carbon::setTestNow('2027-01-04 09:00:00');   // pazartesi
        $this->artisan('hrm:rapor-gonder')->assertSuccessful();
        Notification::assertSentToTimes($this->u['ik'], ReportReady::class, 1);
        Notification::assertNotSentTo($this->u['sahip'], ReportReady::class);
        Notification::assertSentTo($this->u['ik'], ReportReady::class, fn ($n) => $n->body() === 'Haftalık' && str_contains($n->path(), "/ik/rapor/kayitli/{$weekly->id}"));

        $this->artisan('hrm:rapor-gonder')->assertSuccessful();   // aynı gün ikinci kez gitmez
        Notification::assertSentToTimes($this->u['ik'], ReportReady::class, 1);

        Carbon::setTestNow('2027-02-01 09:00:00');   // ayın 1'i (pazartesi): aylık gider, haftalık da yeni gün olduğu için gider
        $this->artisan('hrm:rapor-gonder')->assertSuccessful();
        Notification::assertSentToTimes($this->u['sahip'], ReportReady::class, 1);
        $this->inA();
        $this->assertNotNull($monthly->fresh()->last_sent_at);
    }

    public function test_firma_izolasyonu_raporlar_ve_kayitli_raporlar(): void
    {
        $this->inA();
        $r = HrmSavedReport::create(['name' => 'A raporu', 'source' => 'personel', 'measure' => 'headcount', 'range_key' => 'year', 'created_by_user_id' => $this->u['ik']->id]);

        $this->as('bsahip')->get($this->url("/ik/rapor/kayitli/{$r->id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->put($this->url("/ik/rapor/kayitli/{$r->id}/gonderim", 'firmab'), ['schedule' => 'weekly', 'recipients' => [$this->u['bsahip']->id]])->assertNotFound();
        $this->as('bsahip')->delete($this->url("/ik/rapor/kayitli/{$r->id}", 'firmab'))->assertNotFound();

        $csv = $this->as('bsahip')->get($this->url('/ik/rapor/disa-aktar?alan=personel', 'firmab'))->assertOk()->streamedContent();
        $this->assertStringContainsString("Toplam personel;kişi\nToplam;0", $csv);
        $this->assertStringNotContainsString('Üretim', $csv);

        $this->inB();
        $this->assertSame(0, HrmSavedReport::count());
        $this->inA();
        $this->assertNotNull(HrmSavedReport::find($r->id));
    }
}
