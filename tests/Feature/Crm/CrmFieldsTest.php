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

/** CRM 4A: yeni alanlar, alan kuralları, etiketler, filtreler, bildirimler, e-posta hesabı, rapor ve ana sayfa. */
class CrmFieldsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_gorev_oncelik_ve_baslangic_kaydedilir(): void
    {
        $this->as('uye')->post($this->url('/crm/gorevler'), ['title' => 'Onemli', 'status' => 'assigned', 'priority' => 'high', 'start_at' => '2027-03-01T09:00'])->assertRedirect();

        $this->inOrg($this->a);
        $t = Task::firstOrFail();
        $this->assertSame('high', $t->priority);
        $this->assertSame('2027-03-01 06:00', $t->start_at->format('Y-m-d H:i'));
        $this->as('uye')->get($this->url('/crm/gorevler/'.$t->id))->assertOk()->assertSee('Yüksek');
        $this->as('uye')->get($this->url('/crm/gorevler?oncelik=low'))->assertOk()->assertDontSee('Onemli');
        $this->as('uye')->get($this->url('/crm/gorevler?oncelik=high'))->assertOk()->assertSee('Onemli');
        $this->as('uye')->post($this->url('/crm/gorevler'), ['title' => 'Bozuk', 'status' => 'assigned', 'priority' => 'acil'])->assertSessionHasErrors('priority');
    }

    public function test_gorev_tamamlaninca_bagli_kaydin_gecmisine_yazilir(): void
    {
        $company = $this->company('Acme', 'uye');
        $task = $this->task('Teklif gonder', 'uye', ['related_type' => 'company', 'related_id' => $company->id]);
        $this->task('Baglantisiz', 'uye');

        $this->as('uye')->post($this->url('/crm/gorevler/'.$task->id.'/durum'), ['status' => 'done'])->assertRedirect();
        // Aynı duruma tekrar geçmek ikinci satır üretmez
        $this->as('uye')->post($this->url('/crm/gorevler/'.$task->id.'/durum'), ['status' => 'done'])->assertRedirect();

        $this->inOrg($this->a);
        $this->assertSame(1, Activity::where('related_type', 'company')->where('subject', 'Görev tamamlandı: Teklif gonder')->count());
        $this->as('uye')->get($this->url('/crm/sirketler/'.$company->id))->assertOk()->assertSee('Görev tamamlandı: Teklif gonder');
    }

    public function test_potansiyel_yeni_alanlari(): void
    {
        $this->as('uye')->post($this->url('/crm/potansiyeller'), [
            'first_name' => 'Deniz', 'interest' => 'Web sitesi', 'last_contact_on' => '2027-01-10', 'next_follow_up_on' => '2027-01-20',
        ])->assertRedirect();

        $this->inOrg($this->a);
        $lead = Lead::firstOrFail();
        $this->assertSame('Web sitesi', $lead->interest);
        $this->assertSame('2027-01-20', $lead->next_follow_up_on->format('Y-m-d'));
        $this->as('uye')->get($this->url('/crm/potansiyeller/'.$lead->id))->assertOk()->assertSee('Web sitesi')->assertSee('20.01.2027');
    }

    public function test_firsat_kaynak_ve_olasilik(): void
    {
        $this->inOrg($this->a);
        $stage = Stage::where('name', 'Görüşme')->firstOrFail();
        $source = CrmOption::where('type', CrmOption::TYPE_LEAD_SOURCE)->firstOrFail();

        $this->as('uye')->post($this->url('/crm/firsatlar'), [
            'name' => 'Yeni is', 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'currency' => 'TRY', 'probability' => 60, 'source_id' => $source->id,
        ])->assertRedirect();
        $this->inOrg($this->a);
        $opp = Opportunity::firstOrFail();
        $this->assertSame(60, $opp->probability);
        $this->assertSame($source->id, $opp->source_id);
        $this->as('uye')->get($this->url('/crm/firsatlar/'.$opp->id))->assertOk()->assertSee('%60');

        $this->as('uye')->post($this->url('/crm/firsatlar'), ['name' => 'Bozuk', 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'currency' => 'TRY', 'probability' => 150])->assertSessionHasErrors('probability');
        $this->as('uye')->post($this->url('/crm/firsatlar'), ['name' => 'Yabanci', 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'currency' => 'TRY', 'source_id' => 999999])->assertStatus(422);
    }

    public function test_alan_kurallari_zorunlu_ve_gizli(): void
    {
        $this->as('uye')->get($this->url('/crm/ayarlar/alanlar'))->assertForbidden();
        $this->as('uye')->put($this->url('/crm/ayarlar/alanlar/lead'), ['required' => ['email' => 1]])->assertForbidden();

        $this->as('sahip')->put($this->url('/crm/ayarlar/alanlar/lead'), ['required' => ['email' => 1, 'phone' => 1], 'hidden' => ['phone' => 1, 'interest' => 1]])->assertRedirect();
        $this->inOrg($this->a);
        $this->assertTrue(FieldRule::where('entity', 'lead')->where('field', 'email')->firstOrFail()->required);
        $this->assertFalse(FieldRule::where('entity', 'lead')->where('field', 'phone')->firstOrFail()->required, 'gizli alan zorunlu olamaz');

        // Zorunlu e-posta boşsa kayıt açılmaz
        $this->as('uye')->post($this->url('/crm/potansiyeller'), ['first_name' => 'Ali'])->assertSessionHasErrors('email');
        $this->as('uye')->post($this->url('/crm/potansiyeller'), ['first_name' => 'Ali', 'email' => 'ali@test.com'])->assertRedirect();

        // Form: zorunlu işaretli, gizli alan görünmez
        $this->as('uye')->get($this->url('/crm/potansiyeller/yeni'))->assertOk()->assertSee('E-posta *', false)->assertDontSee('İlgilenilen ürün/hizmet')->assertSee('Son iletişim tarihi');

        // Diğer alanlar ve firma B etkilenmez
        $this->as('bsahip')->get($this->url('/crm/potansiyeller/yeni', 'firmab'))->assertOk()->assertDontSee('E-posta *', false)->assertSee('İlgilenilen ürün/hizmet');
    }

    public function test_gizli_alanli_firsat_duzenlenince_veri_silinmez(): void
    {
        $company = $this->company('Acme', 'sahip');
        $this->inOrg($this->a);
        $stage = Stage::where('name', 'Görüşme')->firstOrFail();
        $opp = Opportunity::create(['name' => 'F', 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'company_id' => $company->id, 'amount' => 500, 'currency' => 'TRY',
            'owner_membership_id' => $this->m['sahip']->id, 'created_by_membership_id' => $this->m['sahip']->id]);

        $this->as('sahip')->put($this->url('/crm/ayarlar/alanlar/opportunity'), ['hidden' => ['company_id' => 1, 'amount' => 1]])->assertRedirect();
        $this->as('sahip')->put($this->url('/crm/firsatlar/'.$opp->id), ['name' => 'F2', 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'currency' => 'TRY'])->assertRedirect();

        $this->inOrg($this->a);
        $fresh = $opp->fresh();
        $this->assertSame('F2', $fresh->name);
        $this->assertSame($company->id, $fresh->company_id);
        $this->assertEquals(500, $fresh->amount);
    }

    public function test_etiketler_listelenir_adlandirilir_kaldirilir(): void
    {
        $this->company('A Sirketi', 'sahip', ['labels' => ['vip', 'Onemli']]);
        $this->company('B Sirketi', 'sahip', ['labels' => ['vip']]);

        $this->as('uye')->get($this->url('/crm/ayarlar/etiketler'))->assertForbidden();
        $this->as('sahip')->get($this->url('/crm/ayarlar/etiketler'))->assertOk()->assertSee('vip')->assertSee('2 kayıt');

        $this->as('sahip')->put($this->url('/crm/ayarlar/etiketler'), ['old' => 'vip', 'name' => 'premium'])->assertRedirect();
        $this->inOrg($this->a);
        $this->assertSame(2, Company::get()->filter(fn ($c) => in_array('premium', (array) $c->labels, true))->count());
        $this->assertSame(0, Company::get()->filter(fn ($c) => in_array('vip', (array) $c->labels, true))->count());

        $this->as('sahip')->delete($this->url('/crm/ayarlar/etiketler'), ['old' => 'premium'])->assertRedirect();
        $this->inOrg($this->a);
        $this->assertSame(0, Company::get()->filter(fn ($c) => in_array('premium', (array) $c->labels, true))->count());
        $this->assertSame(1, Company::get()->filter(fn ($c) => in_array('Onemli', (array) $c->labels, true))->count());
    }

    public function test_liste_filtreleri_etiket_ve_tarih(): void
    {
        $this->company('Etiketli Sirket', 'sahip', ['labels' => ['vip']]);
        $this->company('Etiketsiz Sirket', 'sahip');
        $eski = $this->company('Eski Sirket', 'sahip');
        $this->inOrg($this->a);
        Company::whereKey($eski->id)->update(['created_at' => '2026-01-15 10:00:00']);

        $this->as('sahip')->get($this->url('/crm/sirketler?etiket=vip'))->assertOk()->assertSee('Etiketli Sirket')->assertDontSee('Etiketsiz Sirket');
        $this->as('sahip')->get($this->url('/crm/sirketler?bas=2026-01-01&son=2026-01-31'))->assertOk()->assertSee('Eski Sirket')->assertDontSee('Etiketli Sirket');
        $this->as('sahip')->get($this->url('/crm/sirketler?bas=2026-02-01'))->assertOk()->assertDontSee('Eski Sirket')->assertSee('Etiketli Sirket');
        $this->as('sahip')->get($this->url('/crm/sirketler?bas=gecersiz'))->assertOk()->assertSee('Eski Sirket');
        $this->as('sahip')->get($this->url('/crm/kisiler?etiket=vip&tarih=guncelleme'))->assertOk();
        $this->as('sahip')->get($this->url('/crm/potansiyeller?etiket=vip&bas=2026-01-01'))->assertOk();
        $this->as('sahip')->get($this->url('/crm/firsatlar?etiket=vip&bas=2026-01-01&gorunum=liste'))->assertOk();
    }

    public function test_kayit_atanma_ve_firsat_asama_bildirimi(): void
    {
        Notification::fake();

        $this->as('sahip')->post($this->url('/crm/sirketler'), ['name' => 'Atanan Sirket', 'owner_membership_id' => $this->m['uye']->id])->assertRedirect();
        Notification::assertSentTo($this->u['uye'], CrmNotification::class, fn ($n) => $n->title() === 'Size bir kayıt atandı' && str_contains($n->body(), 'Atanan Sirket'));

        // Kendine atama bildirim üretmez
        $this->as('uye')->post($this->url('/crm/sirketler'), ['name' => 'Kendi Sirketim'])->assertRedirect();
        Notification::assertSentToTimes($this->u['uye'], CrmNotification::class, 1);

        // Fırsat aşaması başkası tarafından değişirse sorumluya bildirim gider
        $this->inOrg($this->a);
        $g = Stage::where('name', 'Görüşme')->firstOrFail();
        $t = Stage::where('name', 'Teklif')->firstOrFail();
        $opp = Opportunity::create(['name' => 'Asamali', 'pipeline_id' => $g->pipeline_id, 'stage_id' => $g->id, 'currency' => 'TRY', 'owner_membership_id' => $this->m['uye']->id, 'created_by_membership_id' => $this->m['uye']->id]);
        $this->as('sahip')->post($this->url('/crm/firsatlar/'.$opp->id.'/asama'), ['stage_id' => $t->id])->assertRedirect();
        Notification::assertSentTo($this->u['uye'], CrmNotification::class, fn ($n) => $n->title() === 'Kayıtta değişiklik' && str_contains($n->body(), 'Teklif'));

        // Aynı aşamaya taşımak yeni bildirim üretmez; kişi kendi taşırsa da gitmez
        $count = 2;
        $this->as('sahip')->post($this->url('/crm/firsatlar/'.$opp->id.'/asama'), ['stage_id' => $t->id])->assertRedirect();
        $this->as('uye')->post($this->url('/crm/firsatlar/'.$opp->id.'/asama'), ['stage_id' => $g->id])->assertRedirect();
        Notification::assertSentToTimes($this->u['uye'], CrmNotification::class, $count);
    }

    public function test_bildirim_tercihi_kayit_ve_gecikme(): void
    {
        Notification::fake();
        $this->inOrg($this->a);
        UserPreference::create(['membership_id' => $this->m['uye2']->id, 'notify_record_assigned' => false, 'notify_task_overdue' => false]);

        $this->as('sahip')->post($this->url('/crm/sirketler'), ['name' => 'Sessiz', 'owner_membership_id' => $this->m['uye2']->id])->assertRedirect();
        Notification::assertNothingSent();

        $late = $this->task('Gecikmis', 'uye', ['due_at' => now()->subHour()]);
        $this->task('Uye2 gecikmis', 'uye2', ['due_at' => now()->subHour()]);
        $this->task('Gelecek', 'uye', ['due_at' => now()->addDay()]);

        Artisan::call('crm:gorev-hatirlat');
        Notification::assertSentToTimes($this->u['uye'], CrmNotification::class, 1);
        Notification::assertSentTo($this->u['uye'], CrmNotification::class, fn ($n) => $n->title() === 'CRM görevi gecikti');
        Notification::assertNotSentTo($this->u['uye2'], CrmNotification::class);

        Artisan::call('crm:gorev-hatirlat');
        Notification::assertSentToTimes($this->u['uye'], CrmNotification::class, 1);
        $this->inOrg($this->a);
        $this->assertNotNull($late->fresh()->overdue_notified_at);
    }

    public function test_basarisiz_eposta_kayda_islenir(): void
    {
        config(['mail.default' => 'kirik', 'mail.mailers.kirik' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 2]]);
        $company = $this->company('Acme', 'uye', ['email' => 'info@acme.test']);

        $this->as('uye')->post($this->url('/crm/eposta/gonder'), ['related_type' => 'company', 'related_id' => $company->id, 'to' => 'info@acme.test', 'subject' => 'Selam', 'body' => 'Metin'])
            ->assertRedirect()->assertSessionHas('error');

        $this->inOrg($this->a);
        $a = Activity::where('type', 'email')->firstOrFail();
        $this->assertSame('failed', $a->status);
        $this->as('uye')->get($this->url('/crm/sirketler/'.$company->id))->assertOk()->assertSee('Gönderilemedi');
    }

    public function test_basarili_eposta_durumu_gonderildi(): void
    {
        $company = $this->company('Acme', 'uye');
        $this->as('uye')->post($this->url('/crm/eposta/gonder'), ['related_type' => 'company', 'related_id' => $company->id, 'to' => 'info@acme.test', 'subject' => 'Selam', 'body' => 'Metin'])->assertRedirect();

        $this->inOrg($this->a);
        $this->assertSame('sent', Activity::where('type', 'email')->firstOrFail()->status);
    }

    public function test_kullanici_eposta_hesabi(): void
    {
        // Yerel, çözülemeyen ve iç ağ adresleri reddedilir
        foreach (['127.0.0.1', '10.0.0.5', 'yok.bu-alan-adi-gecersiz.invalid'] as $host) {
            $this->as('uye')->put($this->url('/crm/bildirim-tercihleri/eposta-hesabi'), ['smtp_host' => $host, 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'smtp_username' => 'u', 'smtp_password' => 'p'])->assertSessionHasErrors('smtp_host');
        }
        $this->as('uye')->put($this->url('/crm/bildirim-tercihleri/eposta-hesabi'), ['smtp_host' => '8.8.8.8', 'smtp_port' => 8080, 'smtp_encryption' => 'tls', 'smtp_username' => 'u', 'smtp_password' => 'p'])->assertSessionHasErrors('smtp_port');
        $this->as('uye')->put($this->url('/crm/bildirim-tercihleri/eposta-hesabi'), ['smtp_host' => '8.8.8.8', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'smtp_username' => 'u'])->assertSessionHasErrors('smtp_password');
        $this->as('gorur')->put($this->url('/crm/bildirim-tercihleri/eposta-hesabi'), ['smtp_host' => '8.8.8.8', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'smtp_username' => 'u', 'smtp_password' => 'p'])->assertForbidden();

        $this->as('uye')->put($this->url('/crm/bildirim-tercihleri/eposta-hesabi'), ['smtp_host' => '8.8.8.8', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'smtp_username' => 'kullanici@firma.test', 'smtp_password' => 'gizli-sifre'])->assertSessionHasNoErrors();
        $this->inOrg($this->a);
        $p = UserPreference::forMembership($this->m['uye']->id);
        $this->assertTrue($p->hasSmtp());
        $this->assertSame('gizli-sifre', $p->smtp_password);
        $this->assertNotSame('gizli-sifre', DB::table('crm_user_preferences')->where('membership_id', $this->m['uye']->id)->value('smtp_password'), 'şifre şifreli saklanmalı');

        // Sayfada şifre görünmez; boş şifre mevcut şifreyi korur
        $this->as('uye')->get($this->url('/crm/bildirim-tercihleri'))->assertOk()->assertSee('kullanici@firma.test')->assertDontSee('gizli-sifre');
        $this->as('uye')->put($this->url('/crm/bildirim-tercihleri/eposta-hesabi'), ['smtp_host' => '8.8.8.8', 'smtp_port' => 465, 'smtp_encryption' => 'ssl', 'smtp_username' => 'kullanici@firma.test'])->assertSessionHasNoErrors();
        $this->inOrg($this->a);
        $this->assertSame('gizli-sifre', UserPreference::forMembership($this->m['uye']->id)->smtp_password);

        $this->as('uye')->delete($this->url('/crm/bildirim-tercihleri/eposta-hesabi'))->assertRedirect();
        $this->inOrg($this->a);
        $this->assertFalse(UserPreference::forMembership($this->m['uye']->id)->hasSmtp());
    }

    public function test_ana_sayfa_kartlari(): void
    {
        $this->task('Yaklasan is', 'uye', ['due_at' => now()->addDays(2)]);
        $this->task('Gecikmis is', 'uye', ['due_at' => now()->subDay()]);
        $this->task('Uzak is', 'uye', ['due_at' => now()->addDays(30)]);
        $this->task('Baskasinin yaklasani', 'sahip', ['due_at' => now()->addDays(2)]);
        $company = $this->company('Acme', 'uye');
        $this->inOrg($this->a);
        Activity::create(['type' => 'call', 'subject' => 'Son gorusme', 'occurred_at' => now(), 'related_type' => 'company', 'related_id' => $company->id, 'created_by_membership_id' => $this->m['uye']->id]);
        $gizli = $this->company('Gizli', 'sahip');
        $this->inOrg($this->a);
        Activity::create(['type' => 'note', 'subject' => 'Gizli not', 'occurred_at' => now(), 'related_type' => 'company', 'related_id' => $gizli->id, 'created_by_membership_id' => $this->m['sahip']->id]);
        $this->opp('Hatta firsat', 'uye');

        $page = $this->as('uye')->get($this->url('/crm'))->assertOk();
        $page->assertSee('Yaklaşan görevlerim')->assertSee('Yaklasan is')->assertSee('Gecikmis is')->assertDontSee('Uzak is')->assertDontSee('Baskasinin yaklasani')
            ->assertSee('Son gorusme')->assertDontSee('Gizli not')->assertSee('Aşamalara göre fırsatlar')->assertSee('Görüşme');
        $this->as('sahip')->get($this->url('/crm'))->assertOk()->assertSee('Gizli not');
    }

    public function test_raporlar(): void
    {
        $this->as('uye')->get($this->url('/crm/raporlar'))->assertForbidden();

        $this->inOrg($this->a);
        $kazanc = Stage::where('name', 'Kazanç')->firstOrFail();
        $kayip = Stage::where('name', 'Kayıp')->firstOrFail();
        foreach ([[$kazanc, 1000], [$kazanc, 500], [$kayip, 200]] as [$stage, $amount]) {
            Opportunity::create(['name' => 'R'.$amount, 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'amount' => $amount, 'currency' => 'TRY', 'closed_at' => now(),
                'owner_membership_id' => $this->m['uye']->id, 'created_by_membership_id' => $this->m['uye']->id]);
        }
        $src = CrmOption::where('type', CrmOption::TYPE_LEAD_SOURCE)->where('name', 'Telefon')->firstOrFail();
        Lead::create(['first_name' => 'L1', 'source_id' => $src->id, 'owner_membership_id' => $this->m['uye']->id, 'created_by_membership_id' => $this->m['uye']->id]);
        Lead::create(['first_name' => 'L2', 'source_id' => $src->id, 'converted_at' => now(), 'owner_membership_id' => $this->m['uye']->id, 'created_by_membership_id' => $this->m['uye']->id]);
        // Firma B verisi karışmaz
        $this->inOrg($this->b);
        $bk = Stage::where('name', 'Kazanç')->firstOrFail();
        Opportunity::create(['name' => 'B', 'pipeline_id' => $bk->pipeline_id, 'stage_id' => $bk->id, 'amount' => 9999, 'currency' => 'TRY', 'closed_at' => now(), 'owner_membership_id' => $this->m['bsahip']->id, 'created_by_membership_id' => $this->m['bsahip']->id]);

        $this->as('sahip')->get($this->url('/crm/raporlar'))->assertOk()
            ->assertSee('Kazanma oranı')->assertSee('%67')->assertSee('1.500')->assertDontSee('9.999')->assertSee('Telefon')->assertSee('Uye Kişi');
        $this->as('sahip')->get($this->url('/crm/raporlar?bas=2020-01-01&son=2020-01-31'))->assertOk()->assertDontSee('%67');
        $this->as('sahip')->get($this->url('/crm/raporlar?bas=bozuk&son=bozuk'))->assertOk();
    }
}
