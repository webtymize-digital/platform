<?php

namespace Tests\Feature\Hrm;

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Hrm\Models\HrmApplication;
use Modules\Hrm\Models\HrmCandidate;
use Modules\Hrm\Models\HrmCandidateFile;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmInterview;
use Modules\Hrm\Models\HrmJobPosting;
use Modules\Hrm\Models\HrmPosition;
use Modules\Hrm\Models\HrmSetting;
use Modules\Hrm\Notifications\InterviewReminder;
use Tests\TestCase;

/** Modül 5 - İşe alım: ilanlar, adaylar, başvurular, görüşmeler, teklif, işe alım, havuz, rapor, saklama ve A/B izolasyonu. */
class RecruitmentTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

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
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'ise_alim' => true], 'features' => []]);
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

        $this->as('sahip')->get($this->url('/ik/ise-alim'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/ise-alim', 'firmab'))->assertOk();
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

    private function posting(string $title = 'Yazılım Geliştirici', array $extra = []): HrmJobPosting
    {
        $this->inA();

        return HrmJobPosting::create($extra + ['title' => $title, 'status' => 'open', 'openings' => 1, 'posted_at' => today()->toDateString()]);
    }

    private function candidate(array $extra = []): HrmCandidate
    {
        static $n = 0;
        $n++;
        $this->inA();

        return HrmCandidate::create($extra + ['first_name' => 'Aday'.$n, 'last_name' => 'Soyad'.$n, 'email' => "aday{$n}@test.com", 'retention_until' => today()->addMonths(24)->toDateString()]);
    }

    private function application(HrmCandidate $c, ?HrmJobPosting $p, array $extra = []): HrmApplication
    {
        $this->inA();

        return HrmApplication::create($extra + ['candidate_id' => $c->id, 'posting_id' => $p?->id, 'stage' => 'basvuru', 'outcome' => 'open', 'applied_at' => today()->toDateString()]);
    }

    public function test_ilan_olusturulur_dogrulanir_ve_basvurulu_ilan_silinmez(): void
    {
        $this->as('ik')->post($this->url('/ik/ise-alim/ilanlar'), ['title' => '', 'status' => 'open', 'openings' => 1])->assertSessionHasErrors('title');
        $this->as('ik')->post($this->url('/ik/ise-alim/ilanlar'), ['title' => 'X', 'status' => 'open', 'openings' => 1, 'posted_at' => '2026-12-10', 'deadline' => '2026-12-01'])->assertSessionHasErrors('deadline');

        $this->as('ik')->post($this->url('/ik/ise-alim/ilanlar'), ['title' => 'Muhasebe Uzmanı', 'status' => 'draft', 'openings' => 2, 'description' => 'Tanım'])->assertRedirect();
        $this->inA();
        $p = HrmJobPosting::where('title', 'Muhasebe Uzmanı')->firstOrFail();

        $this->as('ik')->put($this->url("/ik/ise-alim/ilanlar/{$p->id}/durum"), ['status' => 'open'])->assertRedirect();
        $this->inA();
        $this->assertSame('open', $p->fresh()->status);
        $this->assertNotNull($p->fresh()->posted_at);

        $this->application($this->candidate(), $p);
        $this->as('ik')->delete($this->url("/ik/ise-alim/ilanlar/{$p->id}"))->assertSessionHasErrors('posting');
        $this->inA();
        $this->assertNotNull(HrmJobPosting::find($p->id));

        $empty = $this->posting('Boş ilan');
        $this->as('ik')->delete($this->url("/ik/ise-alim/ilanlar/{$empty->id}"))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmJobPosting::find($empty->id));
    }

    public function test_personel_rolu_modulu_goremez(): void
    {
        $this->as('personel')->get($this->url('/ik/ise-alim'))->assertForbidden();
        $this->as('personel')->get($this->url('/ik/ise-alim/adaylar'))->assertForbidden();
        $this->as('personel')->post($this->url('/ik/ise-alim/ilanlar'), ['title' => 'X', 'status' => 'open', 'openings' => 1])->assertForbidden();
    }

    public function test_aday_ozgecmis_ve_ilk_basvuruyla_olusur_saklama_suresi_baslar(): void
    {
        $p = $this->posting();

        $this->as('ik')->post($this->url('/ik/ise-alim/adaylar'), [
            'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'email' => 'ayse@test.com', 'source' => 'LinkedIn', 'posting_id' => $p->id,
            'skills' => 'PHP, Laravel', 'resume' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $this->inA();
        $c = HrmCandidate::where('email', 'ayse@test.com')->firstOrFail();
        $this->assertSame(today()->addMonths(24)->toDateString(), $c->retention_until->toDateString());
        $app = $c->applications()->firstOrFail();
        $this->assertSame($p->id, $app->posting_id);
        $this->assertSame('basvuru', $app->stage);
        $this->assertSame(1, $app->events()->count());
        $this->assertSame(1, $c->files()->where('is_resume', true)->count());

        $file = $c->files()->firstOrFail();
        $this->as('ik')->get($this->url("/ik/ise-alim/adaylar/{$c->id}/dosya/{$file->id}"))->assertOk();
        $this->as('personel')->get($this->url("/ik/ise-alim/adaylar/{$c->id}/dosya/{$file->id}"))->assertForbidden();

        // Core'un genel indirme adresinden verilmez
        $rule = FileStorage::ownerRule((new HrmCandidate)->getMorphClass());
        $this->assertNotNull($rule);
        $this->assertFalse($rule($this->u['personel'], new \App\Core\Files\Models\StoredFile));
    }

    public function test_aday_dogrulama_ve_ilansiz_havuz_basvurusu(): void
    {
        $this->as('ik')->post($this->url('/ik/ise-alim/adaylar'), ['first_name' => '', 'last_name' => 'X', 'email' => 'bozuk'])->assertSessionHasErrors(['first_name', 'email']);

        $this->as('ik')->post($this->url('/ik/ise-alim/adaylar'), ['first_name' => 'Havuz', 'last_name' => 'Adayı', 'tags' => 'php, istanbul'])->assertRedirect();
        $this->inA();
        $c = HrmCandidate::where('first_name', 'Havuz')->firstOrFail();
        $this->assertNull($c->applications()->firstOrFail()->posting_id);
        $this->assertSame(['php', 'istanbul'], $c->tagList());
    }

    public function test_asama_degisir_gecmise_yazilir_gecersiz_asama_ve_kapali_basvuru_reddedilir(): void
    {
        $a = $this->application($this->candidate(), $this->posting());

        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/asama"), ['stage' => 'on_degerlendirme', 'note' => 'CV uygun'])->assertRedirect();
        $this->inA();
        $this->assertSame('on_degerlendirme', $a->fresh()->stage);
        $this->assertSame(['on_degerlendirme'], $a->events()->pluck('to_stage')->all());   // ilk 'basvuru' olayını yalnızca kayıt ekranı yazar, bu test kaydı doğrudan oluşturur

        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/asama"), ['stage' => 'ise_alim'])->assertSessionHasErrors('stage');
        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/asama"), ['stage' => 'uydurma'])->assertSessionHasErrors('stage');

        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/olumsuz"), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/olumsuz"), ['reason' => 'Deneyim yetersiz'])->assertRedirect();
        $this->inA();
        $this->assertSame('rejected', $a->fresh()->outcome);
        $this->assertSame('Deneyim yetersiz', $a->fresh()->reject_reason);

        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/asama"), ['stage' => 'gorusme'])->assertSessionHasErrors('application');

        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/yeniden-ac"))->assertRedirect();
        $this->inA();
        $this->assertSame('open', $a->fresh()->outcome);
    }

    public function test_ayni_ilana_ikinci_acik_basvuru_olmaz_farkli_ilana_ayri_takip_edilir(): void
    {
        $p1 = $this->posting('İlan 1');
        $p2 = $this->posting('İlan 2');
        $c = $this->candidate();
        $this->application($c, $p1);

        $this->as('ik')->post($this->url("/ik/ise-alim/adaylar/{$c->id}/basvuru"), ['posting_id' => $p1->id])->assertSessionHasErrors('posting_id');
        $this->as('ik')->post($this->url("/ik/ise-alim/adaylar/{$c->id}/basvuru"), ['posting_id' => $p2->id])->assertRedirect();

        $this->inA();
        $apps = $c->applications()->get();
        $this->assertCount(2, $apps);

        // birini olumsuz yapmak diğerini etkilemez
        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$apps[0]->id}/olumsuz"), ['reason' => 'Uygun değil'])->assertRedirect();
        $this->inA();
        $this->assertSame('open', $apps[1]->fresh()->outcome);
    }

    public function test_gorusme_planlanir_asama_gorusmeye_gecer_sonuc_yazilir(): void
    {
        $a = $this->application($this->candidate(), $this->posting());
        $this->inA();
        $interviewer = HrmEmployee::create(['employee_number' => 'G1', 'first_name' => 'Görüşmeci', 'last_name' => 'Kişi']);

        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/gorusme"), ['scheduled_at' => now()->addDays(2)->format('Y-m-d H:i'), 'interviewer_id' => $interviewer->id, 'location' => 'Ofis'])->assertRedirect();
        $this->inA();
        $this->assertSame('gorusme', $a->fresh()->stage);
        $i = HrmInterview::firstOrFail();
        $this->assertSame($interviewer->id, $i->interviewer_id);

        $this->as('ik')->put($this->url("/ik/ise-alim/gorusmeler/{$i->id}"), ['scheduled_at' => $i->scheduled_at->format('Y-m-d H:i'), 'result' => 'positive', 'notes' => 'İyi'])->assertRedirect();
        $this->inA();
        $this->assertSame('positive', $i->fresh()->result);

        $this->as('ik')->put($this->url("/ik/ise-alim/gorusmeler/{$i->id}"), ['scheduled_at' => $i->scheduled_at->format('Y-m-d H:i'), 'result' => 'garip'])->assertSessionHasErrors('result');
        $this->as('ik')->get($this->url('/ik/ise-alim/gorusmeler'))->assertOk();
    }

    public function test_gorusme_ozelligi_kapaliyken_404(): void
    {
        $a = $this->application($this->candidate(), $this->posting());
        $this->features(['ise_alim.gorusme' => false]);

        $this->as('ik')->get($this->url('/ik/ise-alim/gorusmeler'))->assertNotFound();
        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/gorusme"), ['scheduled_at' => now()->addDay()->format('Y-m-d H:i')])->assertNotFound();
    }

    public function test_hatirlatma_bir_kez_gider_ve_aday_adi_icermez(): void
    {
        Notification::fake();
        $a = $this->application($this->candidate(['first_name' => 'GizliAd']), $this->posting('Tasarımcı'));
        $this->inA();
        $interviewer = HrmEmployee::create(['employee_number' => 'G1', 'first_name' => 'Görüşmeci', 'last_name' => 'Kişi', 'membership_id' => $this->m['ik']->id]);
        $soon = HrmInterview::create(['application_id' => $a->id, 'interviewer_id' => $interviewer->id, 'scheduled_at' => now()->addHours(5), 'result' => 'pending']);
        $far = HrmInterview::create(['application_id' => $a->id, 'scheduled_at' => now()->addDays(5), 'result' => 'pending']);

        $this->artisan('hrm:gorusme-hatirlat')->assertSuccessful();
        Notification::assertSentToTimes($this->u['ik'], InterviewReminder::class, 1);

        $this->inA();
        $this->assertNotNull($soon->fresh()->reminded_at);
        $this->assertNull($far->fresh()->reminded_at);

        $this->artisan('hrm:gorusme-hatirlat')->assertSuccessful();
        Notification::assertSentToTimes($this->u['ik'], InterviewReminder::class, 1);

        Notification::assertSentTo($this->u['ik'], InterviewReminder::class, fn ($n) => ! str_contains($n->body(), 'GizliAd') && str_contains($n->body(), 'Tasarımcı'));
    }

    public function test_teklif_tutari_sifreli_saklanir_ve_teklif_asamasina_gecer(): void
    {
        $a = $this->application($this->candidate(), $this->posting());

        $this->as('ik')->put($this->url("/ik/ise-alim/basvurular/{$a->id}/teklif"), ['offer_amount' => '75000 TL', 'offer_date' => '2026-12-20', 'offer_status' => 'pending', 'offer_note' => 'Net'])->assertRedirect();

        $this->inA();
        $this->assertSame('teklif', $a->fresh()->stage);
        $this->assertSame('75000 TL', $a->fresh()->offer_amount);
        $raw = DB::table('hrm_applications')->where('id', $a->id)->value('offer_amount');
        $this->assertNotSame('75000 TL', $raw);
        $this->assertStringNotContainsString('75000', (string) $raw);

        // işlem kaydına tutar yazılmaz
        $this->assertFalse(\App\Core\Audit\Models\AuditLog::where('description', 'like', '%75000%')->exists());

        $this->as('ik')->put($this->url("/ik/ise-alim/basvurular/{$a->id}/teklif"), ['offer_status' => 'bilinmez'])->assertSessionHasErrors('offer_status');
    }

    public function test_ise_alim_personel_kaydina_donusur_bilgiler_tasinir(): void
    {
        $this->inA();
        $dept = HrmDepartment::create(['name' => 'Yazılım']);
        $pos = HrmPosition::create(['name' => 'Geliştirici']);
        $p = $this->posting('Geliştirici', ['department_id' => $dept->id, 'position_id' => $pos->id, 'employment_type' => 'tam_zamanli']);
        $c = $this->candidate(['first_name' => 'Zeynep', 'last_name' => 'Kaya', 'email' => 'zeynep@test.com', 'phone' => '0555']);
        $a = $this->application($c, $p);

        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/ise-al"), ['create_employee' => 1, 'hire_date' => '2027-01-04'])->assertRedirect();

        $this->inA();
        $e = HrmEmployee::where('email', 'zeynep@test.com')->firstOrFail();
        $this->assertSame('Zeynep', $e->first_name);
        $this->assertSame($dept->id, $e->department_id);
        $this->assertSame($pos->id, $e->position_id);
        $this->assertSame('tam_zamanli', $e->employment_type);
        $this->assertSame('2027-01-04', $e->hire_date->toDateString());
        $this->assertNotEmpty($e->employee_number);
        $this->assertSame($e->id, $c->fresh()->employee_id);
        $this->assertSame('hired', $a->fresh()->outcome);
        $this->assertSame('ise_alim', $a->fresh()->stage);
        $this->assertGreaterThanOrEqual(3, $e->histories()->count());

        // aynı aday ikinci kez dönüştürülemez
        $a2 = $this->application($c, $this->posting('Başka'));
        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a2->id}/ise-al"), ['create_employee' => 1, 'hire_date' => '2027-01-04'])->assertSessionHasErrors('create_employee');
        $this->inA();
        $this->assertSame(1, HrmEmployee::where('email', 'zeynep@test.com')->count());

        // tarih zorunlu
        $a3 = $this->application($this->candidate(), $p);
        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a3->id}/ise-al"), ['create_employee' => 1])->assertSessionHasErrors('hire_date');
    }

    public function test_donusturmeden_ise_alindi_isaretlenir_ve_ozellik_kapaliyken_donusum_404(): void
    {
        $a = $this->application($this->candidate(), $this->posting());
        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/ise-al"))->assertRedirect();
        $this->inA();
        $this->assertSame('hired', $a->fresh()->outcome);
        $this->assertSame(0, HrmEmployee::count());

        $b = $this->application($this->candidate(), $this->posting('İkinci'));
        $this->features(['ise_alim.personele_donustur' => false]);
        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$b->id}/ise-al"), ['create_employee' => 1, 'hire_date' => '2027-01-04'])->assertNotFound();
        $this->inA();
        $this->assertSame('open', $b->fresh()->outcome);
    }

    public function test_aday_havuzu_yonlendirme_ve_filtre(): void
    {
        $p1 = $this->posting('Eski');
        $p2 = $this->posting('Yeni');
        $c = $this->candidate(['first_name' => 'Havuzlu', 'tags' => 'java']);
        $a = $this->application($c, $p1);
        $other = $this->candidate(['first_name' => 'Süreçte']);
        $this->application($other, $p1);

        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$a->id}/olumsuz"), ['reason' => 'Pozisyon doldu'])->assertRedirect();

        $html = $this->as('ik')->get($this->url('/ik/ise-alim/adaylar?havuz=1'))->assertOk()->getContent();
        $this->assertStringContainsString('Havuzlu', $html);
        $this->assertStringNotContainsString('Süreçte', $html);

        $this->assertStringContainsString('Havuzlu', $this->as('ik')->get($this->url('/ik/ise-alim/adaylar?etiket=java'))->getContent());

        $this->as('ik')->post($this->url("/ik/ise-alim/adaylar/{$c->id}/yonlendir"), ['posting_id' => $p2->id])->assertRedirect();
        $this->inA();
        $this->assertSame(2, $c->applications()->count());
        $this->assertSame(1, $c->applications()->where('outcome', 'open')->count());

        $this->features(['ise_alim.aday_havuzu' => false]);
        $this->as('ik')->post($this->url("/ik/ise-alim/adaylar/{$c->id}/yonlendir"), ['posting_id' => $p1->id])->assertNotFound();
    }

    public function test_rapor_sayilari_ve_disa_aktarim(): void
    {
        $p1 = $this->posting('Rapor İlanı');
        $c1 = $this->candidate(['source' => 'LinkedIn']);
        $c2 = $this->candidate(['source' => 'LinkedIn']);
        $c3 = $this->candidate(['source' => 'Referans']);
        $this->application($c1, $p1, ['outcome' => 'hired', 'stage' => 'ise_alim', 'applied_at' => today()->subDays(10)->toDateString(), 'closed_at' => today()->toDateString()]);
        $this->application($c2, $p1, ['outcome' => 'rejected', 'closed_at' => today()->toDateString()]);
        $this->application($c3, $p1);

        $r = $this->as('ik')->get($this->url('/ik/ise-alim/rapor'))->assertOk();
        $r->assertSee('Rapor İlanı')->assertSee('LinkedIn')->assertSee('10 gün')->assertSee('%50');

        $csv = $this->as('ik')->get($this->url('/ik/ise-alim/rapor/disa-aktar'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Rapor İlanı', $csv);
        $this->as('personel')->get($this->url('/ik/ise-alim/rapor'))->assertForbidden();

        $this->features(['ise_alim.raporlar' => false]);
        $this->as('ik')->get($this->url('/ik/ise-alim/rapor'))->assertNotFound();
    }

    public function test_saklama_suresi_dolan_aday_anonimlestirilir_istatistik_kalir(): void
    {
        $p = $this->posting();
        $due = $this->candidate(['first_name' => 'Eski', 'last_name' => 'Aday', 'retention_until' => today()->subDay()->toDateString(), 'notes' => 'özel not']);
        $this->application($due, $p, ['outcome' => 'rejected', 'reject_reason' => 'x', 'closed_at' => today()->toDateString()]);
        $this->as('ik')->post($this->url("/ik/ise-alim/adaylar/{$due->id}/dosya"), ['file' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')])->assertRedirect();
        $fresh = $this->candidate(['first_name' => 'Taze']);
        $busy = $this->candidate(['first_name' => 'Süreçte', 'retention_until' => today()->subDay()->toDateString()]);
        $this->application($busy, $p);

        $html = $this->as('ik')->get($this->url('/ik/ise-alim/saklama'))->assertOk()->getContent();
        $this->assertStringContainsString('Eski', $html);
        $this->assertStringNotContainsString('Taze', $html);
        $this->assertStringNotContainsString('Süreçte', $html);

        // süreci devam eden anonimleştirilemez
        $this->as('ik')->post($this->url("/ik/ise-alim/adaylar/{$busy->id}/anonimlestir"))->assertSessionHasErrors('candidate');

        $this->as('ik')->post($this->url('/ik/ise-alim/saklama/anonimlestir'))->assertRedirect();

        $this->inA();
        $d = $due->fresh();
        $this->assertTrue($d->isAnonymized());
        $this->assertSame('Anonim', $d->first_name);
        $this->assertNull($d->email);
        $this->assertNull($d->notes);
        $this->assertSame(0, HrmCandidateFile::where('candidate_id', $d->id)->count());
        $this->assertSame(1, $d->applications()->count());   // istatistik kalır
        $this->assertFalse($busy->fresh()->isAnonymized());
        $this->assertFalse($fresh->fresh()->isAnonymized());

        // anonimleştirilmiş adayın başvurusu değiştirilemez
        $app = $d->applications()->firstOrFail();
        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$app->id}/yeniden-ac"))->assertSessionHasErrors('application');
    }

    public function test_aday_silinir_surec_devam_edense_silinmez_ve_saklama_suresi_uzar(): void
    {
        $busy = $this->candidate();
        $this->application($busy, $this->posting());
        $this->as('ik')->delete($this->url("/ik/ise-alim/adaylar/{$busy->id}"))->assertSessionHasErrors('candidate');

        $gone = $this->candidate(['retention_until' => today()->subDay()->toDateString()]);
        $this->as('ik')->post($this->url("/ik/ise-alim/adaylar/{$gone->id}/saklama-uzat"))->assertRedirect();
        $this->inA();
        $this->assertTrue($gone->fresh()->retention_until->gt(today()->addMonths(11)));

        $this->as('ik')->delete($this->url("/ik/ise-alim/adaylar/{$gone->id}"))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmCandidate::find($gone->id));
    }

    public function test_saklama_ayari_yalniz_ayar_yetkisiyle_degisir(): void
    {
        $this->as('sahip')->put($this->url('/ik/ise-alim/saklama'), ['months' => 6])->assertRedirect();
        $this->inA();
        $this->assertSame(6, (int) HrmSetting::firstOrFail()->candidate_retention_months);

        $this->as('sahip')->put($this->url('/ik/ise-alim/saklama'), ['months' => 0])->assertSessionHasErrors('months');
        $this->as('personel')->put($this->url('/ik/ise-alim/saklama'), ['months' => 3])->assertForbidden();
    }

    public function test_firmalar_birbirinin_adaylarini_goremez(): void
    {
        $this->inB();
        $bp = HrmJobPosting::create(['title' => 'B İlanı', 'status' => 'open', 'openings' => 1]);
        $bc = HrmCandidate::create(['first_name' => 'Burak', 'last_name' => 'Başka', 'email' => 'burak@b.com']);
        $ba = HrmApplication::create(['candidate_id' => $bc->id, 'posting_id' => $bp->id, 'stage' => 'basvuru', 'outcome' => 'open', 'applied_at' => today()->toDateString()]);
        $bi = HrmInterview::create(['application_id' => $ba->id, 'scheduled_at' => now()->addDay(), 'result' => 'pending']);

        $this->assertStringNotContainsString('Burak', $this->as('ik')->get($this->url('/ik/ise-alim/adaylar'))->getContent());
        $this->assertStringNotContainsString('B İlanı', $this->as('ik')->get($this->url('/ik/ise-alim/ilanlar'))->getContent());

        $this->as('ik')->get($this->url("/ik/ise-alim/adaylar/{$bc->id}"))->assertNotFound();
        $this->as('ik')->put($this->url("/ik/ise-alim/ilanlar/{$bp->id}"), ['title' => 'Ele geçti', 'status' => 'open', 'openings' => 1])->assertNotFound();
        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$ba->id}/asama"), ['stage' => 'gorusme'])->assertNotFound();
        $this->as('ik')->post($this->url("/ik/ise-alim/basvurular/{$ba->id}/ise-al"))->assertNotFound();
        $this->as('ik')->put($this->url("/ik/ise-alim/gorusmeler/{$bi->id}"), ['scheduled_at' => now()->addDay()->format('Y-m-d H:i'), 'result' => 'positive'])->assertNotFound();
        $this->as('ik')->delete($this->url("/ik/ise-alim/adaylar/{$bc->id}"))->assertNotFound();

        // A'nın adayı B'nin ilanına başvuramaz
        $ac = $this->candidate();
        $this->as('ik')->post($this->url("/ik/ise-alim/adaylar/{$ac->id}/basvuru"), ['posting_id' => $bp->id])->assertSessionHasErrors('posting_id');

        $this->inB();
        $this->assertSame('B İlanı', $bp->fresh()->title);
        $this->assertSame('basvuru', $ba->fresh()->stage);
        $this->assertNotNull(HrmCandidate::find($bc->id));
    }
}
