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
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Hrm\Models\HrmCertificate;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmSetting;
use Modules\Hrm\Models\HrmTraining;
use Modules\Hrm\Models\HrmTrainingCategory;
use Modules\Hrm\Models\HrmTrainingParticipant;
use Modules\Hrm\Models\HrmTrainingSurvey;
use Modules\Hrm\Notifications\CertificateExpiring;
use Modules\Hrm\Notifications\TrainingAssigned;
use Tests\TestCase;

/** Modül 9 - Eğitim: eğitimler, kategoriler, atama, katılım, belgeler, takvim, sertifikalar, anket, rapor ve A/B izolasyonu. */
class TrainingTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];
    private HrmEmployee $pers;
    private HrmEmployee $other;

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
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'egitim' => true], 'features' => []]);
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

        $this->as('sahip')->get($this->url('/ik/egitim'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/egitim', 'firmab'))->assertOk();

        $this->inA();
        $this->pers = HrmEmployee::create(['employee_number' => 'P1', 'first_name' => 'Pınar', 'last_name' => 'Personel', 'membership_id' => $this->m['personel']->id]);
        $this->other = HrmEmployee::create(['employee_number' => 'P2', 'first_name' => 'Oya', 'last_name' => 'Diğer']);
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

    private function training(array $extra = []): HrmTraining
    {
        $this->inA();

        return HrmTraining::create($extra + ['title' => 'İş Sağlığı Eğitimi', 'start_date' => today()->addDays(3)->toDateString(), 'duration_hours' => 4, 'trainer_type' => 'internal', 'status' => 'planned']);
    }

    private function enroll(HrmTraining $t, HrmEmployee $e, array $extra = []): HrmTrainingParticipant
    {
        $this->inA();

        return HrmTrainingParticipant::create($extra + ['training_id' => $t->id, 'employee_id' => $e->id]);
    }

    private function certificate(HrmEmployee $e, array $extra = []): HrmCertificate
    {
        $this->inA();

        return HrmCertificate::create($extra + ['employee_id' => $e->id, 'title' => 'İlk Yardım', 'valid_until' => today()->addDays(10)->toDateString()]);
    }

    public function test_egitim_olusturma_dogrulama_ve_yetki(): void
    {
        $base = ['title' => 'Excel', 'start_date' => '2027-02-10', 'trainer_type' => 'external'];
        $this->as('ik')->post($this->url('/ik/egitim'), ['title' => '', 'start_date' => '2027-02-10', 'trainer_type' => 'internal'])->assertSessionHasErrors('title');
        $this->as('ik')->post($this->url('/ik/egitim'), $base + ['start_time' => '25:99'])->assertSessionHasErrors('start_time');
        $this->as('ik')->post($this->url('/ik/egitim'), $base + ['duration_hours' => 0])->assertSessionHasErrors('duration_hours');
        $this->as('ik')->post($this->url('/ik/egitim'), $base + ['category_id' => 9999])->assertSessionHasErrors('category_id');

        $this->as('ik')->post($this->url('/ik/egitim/kategoriler'), ['name' => 'Teknik'])->assertRedirect();
        $this->as('ik')->post($this->url('/ik/egitim/kategoriler'), ['name' => 'Teknik'])->assertSessionHasErrors('name');
        $this->inA();
        $cat = HrmTrainingCategory::where('name', 'Teknik')->firstOrFail();

        $this->as('ik')->post($this->url('/ik/egitim'), $base + ['category_id' => $cat->id, 'start_time' => '09:30', 'duration_hours' => 6.5, 'trainer_name' => 'Ayşe Hoca', 'is_mandatory' => 1])->assertRedirect();
        $this->inA();
        $t = HrmTraining::where('title', 'Excel')->firstOrFail();
        $this->assertSame('planned', $t->status);
        $this->assertTrue($t->is_mandatory);
        $this->assertSame('6,5', $t->hours());

        $this->as('personel')->post($this->url('/ik/egitim'), $base)->assertForbidden();
        $this->as('personel')->get($this->url('/ik/egitim/yeni'))->assertForbidden();
        $this->as('personel')->post($this->url('/ik/egitim/kategoriler'), ['name' => 'X'])->assertForbidden();
        $this->as('personel')->put($this->url("/ik/egitim/{$t->id}"), $base)->assertForbidden();

        $this->as('ik')->delete($this->url("/ik/egitim/kategoriler/{$cat->id}"))->assertRedirect();
        $this->inA();
        $this->assertNull($t->fresh()->category_id);
        $this->assertNotNull(HrmTraining::find($t->id));
    }

    public function test_atama_bildirim_departman_ve_tekrar_atama(): void
    {
        Notification::fake();
        $t = $this->training();
        $this->inA();
        $dept = HrmDepartment::create(['name' => 'Üretim']);
        $this->pers->update(['department_id' => $dept->id]);
        $this->other->update(['department_id' => $dept->id]);

        $this->as('ik')->post($this->url("/ik/egitim/{$t->id}/katilimci"), [])->assertSessionHasErrors('employee_ids');
        $this->as('ik')->post($this->url("/ik/egitim/{$t->id}/katilimci"), ['employee_ids' => [$this->pers->id]])->assertRedirect();
        Notification::assertSentToTimes($this->u['personel'], TrainingAssigned::class, 1);

        // Departmanın tamamı: yeni eklenen yalnızca "other"; "pers" tekrar eklenmez, tekrar bildirim gitmez.
        $this->as('ik')->post($this->url("/ik/egitim/{$t->id}/katilimci"), ['department_id' => $dept->id])->assertRedirect();
        $this->inA();
        $this->assertSame(2, HrmTrainingParticipant::where('training_id', $t->id)->count());
        Notification::assertSentToTimes($this->u['personel'], TrainingAssigned::class, 1);

        $this->as('personel')->post($this->url("/ik/egitim/{$t->id}/katilimci"), ['employee_ids' => [$this->other->id]])->assertForbidden();
    }

    public function test_iptal_edilen_egitime_atama_ve_isaretleme_yapilamaz(): void
    {
        $t = $this->training(['status' => 'cancelled']);
        $p = $this->enroll($t, $this->pers);

        $this->as('ik')->post($this->url("/ik/egitim/{$t->id}/katilimci"), ['employee_ids' => [$this->other->id]])->assertSessionHasErrors('employee_ids');
        $this->as('ik')->put($this->url("/ik/egitim/{$t->id}/katilimci/{$p->id}"), ['attendance' => 'attended'])->assertSessionHasErrors('attendance');
    }

    public function test_katilim_tamamlama_kurallari_ve_katilimci_cikarma(): void
    {
        $t = $this->training();
        $p = $this->enroll($t, $this->pers);
        $url = $this->url("/ik/egitim/{$t->id}/katilimci/{$p->id}");

        $this->as('ik')->put($url, ['attendance' => 'absent', 'completed' => 1])->assertSessionHasErrors('attendance');
        $this->as('ik')->put($url, ['attendance' => 'bilinmez'])->assertSessionHasErrors('attendance');

        $this->as('ik')->put($url, ['attendance' => 'attended', 'completed' => 1])->assertRedirect();
        $this->inA();
        $this->assertTrue($p->fresh()->completed);
        $this->assertNotNull($p->fresh()->completed_at);

        // Katılmadı'ya çevrilince tamamlama da düşer.
        $this->as('ik')->put($url, ['attendance' => 'absent'])->assertRedirect();
        $this->inA();
        $this->assertFalse($p->fresh()->completed);
        $this->assertNull($p->fresh()->completed_at);

        // İşaretlenmiş katılımcı çıkarılamaz, işaretsiz çıkarılır.
        $this->as('ik')->delete($url)->assertSessionHasErrors('participant');
        $fresh = $this->enroll($t, $this->other);
        $this->as('ik')->delete($this->url("/ik/egitim/{$t->id}/katilimci/{$fresh->id}"))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmTrainingParticipant::find($fresh->id));

        $this->as('personel')->put($url, ['attendance' => 'attended'])->assertForbidden();
    }

    public function test_personel_yalniz_atandigi_egitimi_ve_kendi_katilimcisini_gorur(): void
    {
        $mine = $this->training(['title' => 'Benim Eğitimim']);
        $this->enroll($mine, $this->pers);
        $this->enroll($mine, $this->other);
        $theirs = $this->training(['title' => 'Başkasının Eğitimi']);
        $this->enroll($theirs, $this->other);

        $this->as('personel')->get($this->url('/ik/egitim'))->assertOk()->assertSee('Benim Eğitimim')->assertDontSee('Başkasının Eğitimi');
        $this->as('personel')->get($this->url("/ik/egitim/{$theirs->id}"))->assertNotFound();
        $this->as('personel')->get($this->url("/ik/egitim/{$mine->id}"))->assertOk()->assertSee('Pınar Personel')->assertDontSee('Oya Diğer');
        $this->as('ik')->get($this->url('/ik/egitim'))->assertOk()->assertSee('Başkasının Eğitimi');
    }

    public function test_silme_katilimcili_egitimde_reddedilir_bos_egitim_silinir(): void
    {
        $t = $this->training();
        $this->enroll($t, $this->pers);
        $this->as('ik')->delete($this->url("/ik/egitim/{$t->id}"))->assertSessionHasErrors('training');
        $this->as('ik')->put($this->url("/ik/egitim/{$t->id}/durum"), ['status' => 'cancelled'])->assertRedirect();
        $this->inA();
        $this->assertSame('cancelled', $t->fresh()->status);

        $empty = $this->training(['title' => 'Boş']);
        $this->as('ik')->delete($this->url("/ik/egitim/{$empty->id}"))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmTraining::find($empty->id));
    }

    public function test_egitim_belgesi_yukleme_ve_indirme_yetkisi(): void
    {
        $t = $this->training();
        $this->enroll($t, $this->pers);

        $this->as('personel')->post($this->url("/ik/egitim/{$t->id}/belge"), ['file' => UploadedFile::fake()->create('x.pdf', 10)])->assertForbidden();
        $this->as('ik')->post($this->url("/ik/egitim/{$t->id}/belge"), [])->assertSessionHasErrors('file');
        $this->as('ik')->post($this->url("/ik/egitim/{$t->id}/belge"), ['file' => UploadedFile::fake()->create('sunum.pdf', 50), 'title' => 'Sunum'])->assertRedirect();
        $this->inA();
        $file = $t->files()->firstOrFail();

        $this->as('personel')->get($this->url("/ik/egitim/{$t->id}/belge/{$file->id}"))->assertOk();

        $other = $this->training(['title' => 'Başka']);
        $this->enroll($other, $this->other);
        $this->as('personel')->get($this->url("/ik/egitim/{$other->id}/belge/{$file->id}"))->assertNotFound();

        $this->as('personel')->delete($this->url("/ik/egitim/{$t->id}/belge/{$file->id}"))->assertForbidden();
        $this->as('ik')->delete($this->url("/ik/egitim/{$t->id}/belge/{$file->id}"))->assertRedirect();
        $this->inA();
        $this->assertSame(0, $t->files()->count());
    }

    public function test_takvim_ay_gosterir_iptal_edileni_gizler(): void
    {
        $this->training(['title' => 'Takvimdeki Eğitim', 'start_date' => '2027-03-15', 'start_time' => '10:00']);
        $this->training(['title' => 'İptal Edilen', 'start_date' => '2027-03-16', 'status' => 'cancelled']);

        $this->as('ik')->get($this->url('/ik/egitim/takvim?ay=2027-03'))->assertOk()->assertSee('Takvimdeki Eğitim')->assertDontSee('İptal Edilen');
        $this->as('ik')->get($this->url('/ik/egitim/takvim?ay=2027-04'))->assertOk()->assertDontSee('Takvimdeki Eğitim');
        $this->as('ik')->get($this->url('/ik/egitim/takvim?ay=bozuk'))->assertOk();
    }

    public function test_sertifika_ekleme_yenileme_filtre_ve_gorunurluk(): void
    {
        $this->as('personel')->post($this->url('/ik/egitim/sertifikalar'), ['employee_id' => $this->pers->id, 'title' => 'X'])->assertForbidden();
        $this->as('ik')->post($this->url('/ik/egitim/sertifikalar'), ['employee_id' => $this->pers->id, 'title' => ''])->assertSessionHasErrors('title');
        $this->as('ik')->post($this->url('/ik/egitim/sertifikalar'), ['employee_id' => $this->pers->id, 'title' => 'X', 'issued_on' => '2027-05-01', 'valid_until' => '2027-04-01'])->assertSessionHasErrors('valid_until');

        $this->as('ik')->post($this->url('/ik/egitim/sertifikalar'), [
            'employee_id' => $this->pers->id, 'title' => 'İlk Yardım', 'issuer' => 'Kızılay', 'issued_on' => today()->subYear()->toDateString(), 'valid_until' => today()->addDays(10)->toDateString(),
            'file' => UploadedFile::fake()->create('sertifika.pdf', 20),
        ])->assertRedirect();
        $this->inA();
        $old = HrmCertificate::where('title', 'İlk Yardım')->firstOrFail();
        $this->assertNotNull($old->file_id);
        $expired = $this->certificate($this->other, ['title' => 'Forklift', 'valid_until' => today()->subDays(5)->toDateString()]);

        $this->as('ik')->get($this->url('/ik/egitim/sertifikalar?durum=expiring'))->assertOk()->assertSee('İlk Yardım')->assertDontSee('Forklift');
        $this->as('ik')->get($this->url('/ik/egitim/sertifikalar?durum=expired'))->assertOk()->assertSee('Forklift')->assertDontSee('İlk Yardım');

        // Yenileme: eski kayıt silinmez, "yenilendi" olur.
        $this->as('ik')->post($this->url('/ik/egitim/sertifikalar'), ['employee_id' => $this->pers->id, 'title' => 'İlk Yardım', 'valid_until' => today()->addYears(2)->toDateString(), 'renews_id' => $old->id])->assertRedirect();
        $this->inA();
        $this->assertNotNull($old->fresh()->superseded_at);
        $this->assertSame(2, HrmCertificate::where('employee_id', $this->pers->id)->count());
        $this->as('ik')->post($this->url('/ik/egitim/sertifikalar'), ['employee_id' => $this->pers->id, 'title' => 'X', 'renews_id' => $old->id])->assertSessionHasErrors('renews_id');

        // Personel yalnız kendi sertifikalarını görür ve indirir.
        $this->as('personel')->get($this->url('/ik/egitim/sertifikalar'))->assertOk()->assertSee('İlk Yardım')->assertDontSee('Forklift');
        $this->as('personel')->get($this->url("/ik/egitim/sertifikalar/{$old->id}/dosya"))->assertOk();
        $this->as('personel')->delete($this->url("/ik/egitim/sertifikalar/{$old->id}"))->assertForbidden();

        $this->as('ik')->delete($this->url("/ik/egitim/sertifikalar/{$expired->id}"))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmCertificate::find($expired->id));
    }

    public function test_sertifika_ozelligi_kapaliyken_404_ve_hatirlatma_gunu_ayari(): void
    {
        $this->as('sahip')->put($this->url('/ik/egitim/sertifikalar/ayar'), ['days' => 0])->assertSessionHasErrors('days');
        $this->as('ik')->put($this->url('/ik/egitim/sertifikalar/ayar'), ['days' => 45])->assertForbidden();
        $this->as('sahip')->put($this->url('/ik/egitim/sertifikalar/ayar'), ['days' => 45])->assertRedirect();
        $this->inA();
        $this->assertSame(45, (int) HrmSetting::firstOrFail()->certificate_reminder_days);

        $this->features(['egitim.sertifika' => false]);
        $this->as('ik')->get($this->url('/ik/egitim/sertifikalar'))->assertNotFound();
    }

    public function test_sertifika_hatirlatma_komutu_bir_kez_gonderir_yenilenmisi_atlar(): void
    {
        Notification::fake();
        $soon = $this->certificate($this->pers);
        $this->certificate($this->pers, ['title' => 'Uzak', 'valid_until' => today()->addDays(200)->toDateString()]);
        $this->certificate($this->pers, ['title' => 'Eski', 'valid_until' => today()->addDays(5)->toDateString(), 'superseded_at' => now()]);

        $this->artisan('hrm:sertifika-hatirlat')->assertSuccessful();
        Notification::assertSentToTimes($this->u['personel'], CertificateExpiring::class, 1);

        $this->inA();
        $this->assertNotNull($soon->fresh()->reminded_at);

        $this->artisan('hrm:sertifika-hatirlat')->assertSuccessful();
        Notification::assertSentToTimes($this->u['personel'], CertificateExpiring::class, 1);
        Notification::assertSentTo($this->u['personel'], CertificateExpiring::class, fn ($n) => str_contains($n->body(), 'İlk Yardım'));
    }

    public function test_anket_yalniz_katilan_bir_kez_doldurur_sonuclar_isimsiz(): void
    {
        $t = $this->training();
        $p = $this->enroll($t, $this->pers);
        $url = $this->url("/ik/egitim/{$t->id}/anket");
        $payload = ['content_score' => 5, 'trainer_score' => 3, 'comment' => 'gizli-anket-yorumu'];

        // Katılım işaretlenmeden doldurulamaz.
        $this->as('personel')->post($url, $payload)->assertSessionHasErrors('survey');

        $this->inA();
        $p->update(['attendance' => 'attended']);
        $this->as('personel')->post($url, ['content_score' => 9, 'trainer_score' => 3])->assertSessionHasErrors('content_score');
        $this->as('personel')->post($url, $payload)->assertRedirect();
        $this->as('personel')->post($url, $payload)->assertSessionHasErrors('survey');

        $this->inA();
        $this->assertSame(1, HrmTrainingSurvey::where('training_id', $t->id)->count());

        $this->as('ik')->get($this->url("/ik/egitim/{$t->id}"))->assertOk()->assertSee('gizli-anket-yorumu')->assertSee('Anket sonuçları');
        $this->as('personel')->get($this->url("/ik/egitim/{$t->id}"))->assertOk()->assertDontSee('gizli-anket-yorumu');

        // Atanmamış kişi anket dolduramaz.
        $this->as('ik')->post($url, $payload)->assertNotFound();

        $this->features(['egitim.anket' => false]);
        $this->as('personel')->post($url, $payload)->assertNotFound();
    }

    public function test_egitim_gecmisi_kendisi_ve_kapsam(): void
    {
        $t = $this->training(['title' => 'Geçmiş Eğitim']);
        $this->enroll($t, $this->pers, ['attendance' => 'attended', 'completed' => true, 'completed_at' => now()]);
        $this->enroll($t, $this->other);

        $this->as('personel')->get($this->url('/ik/egitim/benim'))->assertOk()->assertSee('Geçmiş Eğitim')->assertSee('<strong>4</strong> saat', false);
        $this->as('personel')->get($this->url("/ik/egitim/personel/{$this->other->id}"))->assertNotFound();
        $this->as('ik')->get($this->url("/ik/egitim/personel/{$this->other->id}"))->assertOk()->assertSee('Oya Diğer');
        // Hesabı personel kaydına bağlı olmayan kullanıcı kendi geçmişini göremez.
        $this->as('sahip')->get($this->url('/ik/egitim/benim'))->assertNotFound();
    }

    public function test_rapor_ve_csv_yetki_ve_formul_korumasi(): void
    {
        $t = $this->training(['title' => '=Formül Eğitim', 'start_date' => today()->toDateString()]);
        $this->enroll($t, $this->pers, ['attendance' => 'attended', 'completed' => true]);
        $this->enroll($t, $this->other);

        $this->as('ik')->get($this->url('/ik/egitim/rapor'))->assertOk()->assertSee('Eğitimlere göre katılım');
        $this->as('personel')->get($this->url('/ik/egitim/rapor/disa-aktar'))->assertForbidden();

        $csv = $this->as('ik')->get($this->url('/ik/egitim/rapor/disa-aktar?tur=egitim'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=Formül Eğitim", $csv);
        $this->assertStringContainsString(';2;1;1;50', $csv);
        $people = $this->as('ik')->get($this->url('/ik/egitim/rapor/disa-aktar?tur=personel'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Pınar Personel', $people);

        // Personel raporda yalnız kendi rakamlarını görür.
        $this->as('personel')->get($this->url('/ik/egitim/rapor'))->assertOk()->assertSee('Pınar Personel')->assertDontSee('Oya Diğer');
    }

    public function test_modul_kapaliyken_404(): void
    {
        $this->inA();
        HrmSetting::firstOrFail()->update(['modules' => ['personel' => true, 'egitim' => false]]);
        $this->as('ik')->get($this->url('/ik/egitim'))->assertNotFound();
    }

    public function test_firma_izolasyonu(): void
    {
        $t = $this->training(['title' => 'A Eğitimi']);
        $p = $this->enroll($t, $this->pers);
        $cert = $this->certificate($this->pers, ['file_id' => null]);

        $this->as('bsahip')->get($this->url("/ik/egitim/{$t->id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->put($this->url("/ik/egitim/{$t->id}/durum", 'firmab'), ['status' => 'cancelled'])->assertNotFound();
        $this->as('bsahip')->post($this->url("/ik/egitim/{$t->id}/katilimci", 'firmab'), ['employee_ids' => [$this->pers->id]])->assertNotFound();
        $this->as('bsahip')->put($this->url("/ik/egitim/{$t->id}/katilimci/{$p->id}", 'firmab'), ['attendance' => 'attended'])->assertNotFound();
        $this->as('bsahip')->delete($this->url("/ik/egitim/sertifikalar/{$cert->id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->get($this->url("/ik/egitim/personel/{$this->pers->id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->get($this->url('/ik/egitim', 'firmab'))->assertOk()->assertDontSee('A Eğitimi');

        $this->inB();
        $this->assertSame(0, HrmTraining::count());
        $this->assertSame(0, HrmTrainingParticipant::count());
        $this->assertSame(0, HrmCertificate::count());

        $this->inA();
        $this->assertSame('planned', $t->fresh()->status);
        $this->assertSame('pending', $p->fresh()->attendance);
    }
}
