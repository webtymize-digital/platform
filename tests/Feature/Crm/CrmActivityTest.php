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
use Modules\Crm\Models\UserPreference;
use Modules\Crm\Notifications\CrmNotification;
use Modules\Crm\Support\CrmDefaults;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** CRM görevleri, aktiviteler, e-posta, bildirimler ve A/B firma izolasyonu. */
class CrmActivityTest extends TestCase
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

    private function company(string $name = 'Acme', string $ownerKey = 'sahip', ?Organization $org = null): Company
    {
        $this->inOrg($org ?? $this->a);

        return Company::create(['name' => $name, 'email' => 'info@acme.test', 'owner_membership_id' => $this->m[$ownerKey]->id, 'created_by_membership_id' => $this->m[$ownerKey]->id]);
    }

    private function task(string $title = 'Ara', string $ownerKey = 'sahip', ?Organization $org = null, array $extra = []): Task
    {
        $this->inOrg($org ?? $this->a);

        return Task::create($extra + ['title' => $title, 'status' => 'assigned', 'owner_membership_id' => $this->m[$ownerKey]->id, 'created_by_membership_id' => $this->m[$ownerKey]->id]);
    }

    public function test_gorev_olusturulur_kayda_baglanir_ve_atanana_bildirim_gider(): void
    {
        Notification::fake();
        $company = $this->company('Acme', 'uye');

        $this->as('uye')->post($this->url('/crm/gorevler'), [
            'title' => 'Teklif hazirla', 'status' => 'assigned', 'due_at' => '2027-02-01T10:00', 'remind_at' => '2027-01-31T09:00',
            'related_type' => 'company', 'related_id' => $company->id, 'owner_membership_id' => $this->m['uye2']->id,
        ])->assertRedirect();

        $this->inOrg($this->a);
        $task = Task::firstOrFail();
        $this->assertSame($company->id, (int) $task->related_id);
        $this->assertSame($this->m['uye2']->id, $task->owner_membership_id);
        $this->assertSame($this->m['uye']->id, $task->created_by_membership_id);
        $this->assertSame('2027-02-01 07:00', $task->due_at->format('Y-m-d H:i')); // Istanbul UTC+3 -> UTC

        Notification::assertSentTo($this->u['uye2'], CrmNotification::class, fn ($n) => $n->title() === 'Size bir CRM görevi atandı');
        Notification::assertNotSentTo($this->u['uye'], CrmNotification::class);

        $this->as('uye2')->get($this->url('/crm/gorevler/'.$task->id))->assertOk()->assertSee('Teklif hazirla');
        $this->as('uye')->get($this->url('/crm/gorevler'))->assertOk()->assertSee('Teklif hazirla')->assertSee('Acme');
    }

    public function test_gorev_gorunurlugu_ve_yetkiler(): void
    {
        $task = $this->task('Gizli gorev', 'sahip');

        $this->as('uye')->get($this->url('/crm/gorevler/'.$task->id))->assertNotFound();
        $this->as('uye')->get($this->url('/crm/gorevler'))->assertOk()->assertDontSee('Gizli gorev');
        $this->as('sahip')->get($this->url('/crm/gorevler'))->assertOk()->assertSee('Gizli gorev');
        $this->as('gorur')->post($this->url('/crm/gorevler'), ['title' => 'X', 'status' => 'assigned'])->assertForbidden();
        $this->as('uye')->post($this->url('/crm/gorevler/'.$task->id.'/durum'), ['status' => 'done'])->assertNotFound();
        $this->as('uye')->delete($this->url('/crm/gorevler/'.$task->id))->assertForbidden();
    }

    public function test_gorev_gorunmeyen_kayda_baglanamaz(): void
    {
        $gizli = $this->company('Gizli Sirket', 'sahip');

        $this->as('uye')->post($this->url('/crm/gorevler'), ['title' => 'X', 'status' => 'assigned', 'related_type' => 'company', 'related_id' => $gizli->id])->assertStatus(422);
        $this->as('uye')->post($this->url('/crm/gorevler'), ['title' => 'X', 'status' => 'assigned', 'owner_membership_id' => $this->m['bsahip']->id])->assertStatus(422);
        $this->inOrg($this->a);
        $this->assertSame(0, Task::count());
    }

    public function test_gorev_durumu_degisir_ve_tamamlanma_zamani_tutulur(): void
    {
        $task = $this->task('Bitir', 'uye');

        $this->as('uye')->post($this->url('/crm/gorevler/'.$task->id.'/durum'), ['status' => 'in_progress'])->assertRedirect();
        $this->inOrg($this->a);
        $this->assertSame('in_progress', $task->fresh()->status);
        $this->assertNull($task->fresh()->completed_at);

        $this->as('uye')->post($this->url('/crm/gorevler/'.$task->id.'/durum'), ['status' => 'done'])->assertRedirect();
        $this->inOrg($this->a);
        $this->assertNotNull($task->fresh()->completed_at);

        $this->as('uye')->post($this->url('/crm/gorevler/'.$task->id.'/durum'), ['status' => 'bozuk'])->assertStatus(422);
        $this->as('uye')->post($this->url('/crm/gorevler/'.$task->id.'/durum'), ['status' => 'assigned'])->assertRedirect();
        $this->inOrg($this->a);
        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_gorev_listesi_filtreleri(): void
    {
        $this->task('Acik gorev', 'sahip');
        $this->task('Biten gorev', 'sahip', null, ['status' => 'done']);
        $this->task('Geciken gorev', 'sahip', null, ['due_at' => now()->subDay()]);

        $this->as('sahip')->get($this->url('/crm/gorevler'))->assertOk()->assertSee('Acik gorev')->assertDontSee('Biten gorev');
        $this->as('sahip')->get($this->url('/crm/gorevler?durum=done'))->assertOk()->assertSee('Biten gorev')->assertDontSee('Acik gorev');
        $this->as('sahip')->get($this->url('/crm/gorevler?durum=gecikmis'))->assertOk()->assertSee('Geciken gorev')->assertDontSee('Acik gorev');
        $this->as('sahip')->get($this->url('/crm/gorevler?durum=hepsi'))->assertOk()->assertSee('Biten gorev')->assertSee('Acik gorev');
    }

    public function test_hatirlatma_komutu_bir_kez_bildirim_gonderir(): void
    {
        Notification::fake();
        $due = $this->task('Hatirla', 'uye', null, ['remind_at' => now()->subMinute()]);
        $this->task('Gelecek', 'uye', null, ['remind_at' => now()->addDay()]);
        $this->task('Biten', 'uye', null, ['remind_at' => now()->subMinute(), 'status' => 'done']);

        Artisan::call('crm:gorev-hatirlat');
        Notification::assertSentToTimes($this->u['uye'], CrmNotification::class, 1);
        Notification::assertSentTo($this->u['uye'], CrmNotification::class, fn ($n) => str_contains($n->body(), 'Hatirla'));

        Artisan::call('crm:gorev-hatirlat');
        Notification::assertSentToTimes($this->u['uye'], CrmNotification::class, 1);

        $this->inOrg($this->a);
        $this->assertNotNull($due->fresh()->reminded_at);
    }

    public function test_bildirim_tercihi_kapaliysa_bildirim_gitmez(): void
    {
        Notification::fake();
        $this->inOrg($this->a);
        UserPreference::create(['membership_id' => $this->m['uye2']->id, 'notify_task_assigned' => false, 'notify_task_reminder' => false, 'notify_mail' => false]);

        $this->as('sahip')->post($this->url('/crm/gorevler'), ['title' => 'Atama', 'status' => 'assigned', 'owner_membership_id' => $this->m['uye2']->id])->assertRedirect();
        $this->task('Hatirla', 'uye2', null, ['remind_at' => now()->subMinute()]);
        Artisan::call('crm:gorev-hatirlat');

        Notification::assertNothingSent();
    }

    public function test_tercih_sayfasi_kaydeder(): void
    {
        $this->as('uye')->get($this->url('/crm/bildirim-tercihleri'))->assertOk()->assertSee('Bildirim Tercihleri');
        $this->as('uye')->put($this->url('/crm/bildirim-tercihleri'), ['notify_mail' => 1])->assertRedirect();

        $this->inOrg($this->a);
        $p = UserPreference::forMembership($this->m['uye']->id);
        $this->assertTrue($p->notify_mail);
        $this->assertFalse($p->notify_task_assigned);
        $this->assertTrue(UserPreference::forMembership($this->m['sahip']->id)->notify_task_assigned);
    }

    public function test_aktivite_eklenir_zaman_cizelgesinde_gorunur_ve_silinir(): void
    {
        $company = $this->company('Acme', 'uye');

        $this->as('uye')->post($this->url('/crm/aktiviteler'), [
            'related_type' => 'company', 'related_id' => $company->id, 'type' => 'call', 'subject' => 'Tanitim aramasi', 'body' => 'Olumlu gecti',
        ])->assertRedirect();

        $this->as('uye')->get($this->url('/crm/sirketler/'.$company->id))->assertOk()->assertSee('Tanitim aramasi')->assertSee('Olumlu gecti')->assertSee('Aktivite Ekle');
        $this->as('sahip')->get($this->url('/crm/aktiviteler'))->assertOk()->assertSee('Tanitim aramasi');

        $this->inOrg($this->a);
        $activity = Activity::firstOrFail();
        $this->as('uye2')->delete($this->url('/crm/aktiviteler/'.$activity->id))->assertNotFound();
        $this->as('uye')->delete($this->url('/crm/aktiviteler/'.$activity->id))->assertRedirect();
        $this->inOrg($this->a);
        $this->assertSame(0, Activity::count());
    }

    public function test_aktivite_gorunmeyen_kayda_eklenemez_ve_listede_gizlenir(): void
    {
        $gizli = $this->company('Gizli', 'sahip');
        $this->inOrg($this->a);
        Activity::create(['type' => 'note', 'subject' => 'Gizli not', 'occurred_at' => now(), 'related_type' => 'company', 'related_id' => $gizli->id, 'created_by_membership_id' => $this->m['sahip']->id]);

        $this->as('uye')->post($this->url('/crm/aktiviteler'), ['related_type' => 'company', 'related_id' => $gizli->id, 'type' => 'note', 'subject' => 'Deneme'])->assertNotFound();
        $this->as('gorur')->post($this->url('/crm/aktiviteler'), ['related_type' => 'company', 'related_id' => $gizli->id, 'type' => 'note', 'subject' => 'Deneme'])->assertForbidden();
        $this->as('uye')->get($this->url('/crm/aktiviteler'))->assertOk()->assertDontSee('Gizli not');
        $this->as('sahip')->get($this->url('/crm/aktiviteler'))->assertOk()->assertSee('Gizli not');
    }

    public function test_eposta_gonderilir_ve_kayda_islenir(): void
    {
        $this->inOrg($this->a);
        $contact = Contact::create(['first_name' => 'Ayse', 'last_name' => 'Kaya', 'email' => 'ayse@musteri.test', 'owner_membership_id' => $this->m['uye']->id, 'created_by_membership_id' => $this->m['uye']->id]);
        $tpl = EmailTemplate::create(['name' => 'Selam', 'subject' => 'Merhaba {ad}', 'body' => 'Sayin {ad} {soyad}, saygilar {gonderen}']);

        $this->as('uye')->post($this->url('/crm/eposta/gonder'), [
            'related_type' => 'contact', 'related_id' => $contact->id, 'to' => 'ayse@musteri.test',
            'subject' => $tpl->subject, 'body' => $tpl->body, 'template_id' => $tpl->id,
        ])->assertRedirect();

        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $mail = $messages->first()->getOriginalMessage();
        $this->assertSame('Merhaba Ayse', $mail->getSubject());
        $this->assertStringContainsString('Sayin Ayse Kaya, saygilar Uye Kişi', $mail->getTextBody());
        $this->assertSame('ayse@musteri.test', $mail->getTo()[0]->getAddress());
        $this->assertSame('uye@test.com', $mail->getReplyTo()[0]->getAddress());

        $this->inOrg($this->a);
        $a = Activity::where('type', 'email')->firstOrFail();
        $this->assertSame('Merhaba Ayse', $a->subject);
        $this->assertSame('ayse@musteri.test', $a->to_email);
        $this->assertSame($contact->id, (int) $a->related_id);
    }

    public function test_eposta_yetki_ve_dogrulama(): void
    {
        $gizli = $this->company('Gizli', 'sahip');
        $ok = ['related_type' => 'company', 'related_id' => $gizli->id, 'to' => 'x@y.test', 'subject' => 'K', 'body' => 'M'];

        $this->as('uye')->post($this->url('/crm/eposta/gonder'), $ok)->assertNotFound();
        $this->as('gorur')->post($this->url('/crm/eposta/gonder'), $ok)->assertForbidden();
        $this->as('sahip')->post($this->url('/crm/eposta/gonder'), ['to' => 'gecersiz'] + $ok)->assertSessionHasErrors('to');
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
        $this->inOrg($this->a);
        $this->assertSame(0, Activity::count());
    }

    public function test_eposta_sablonlari_yalnizca_yonetici(): void
    {
        $this->as('uye')->get($this->url('/crm/ayarlar/eposta-sablonlari'))->assertForbidden();
        $this->as('uye')->post($this->url('/crm/ayarlar/eposta-sablonlari'), ['name' => 'A', 'subject' => 'B', 'body' => 'C'])->assertForbidden();

        $this->as('sahip')->post($this->url('/crm/ayarlar/eposta-sablonlari'), ['name' => 'Karsilama', 'subject' => 'Merhaba', 'body' => 'Metin'])->assertRedirect();
        $this->as('sahip')->get($this->url('/crm/ayarlar/eposta-sablonlari'))->assertOk()->assertSee('Karsilama');

        $this->inOrg($this->a);
        $t = EmailTemplate::firstOrFail();
        $this->as('sahip')->put($this->url('/crm/ayarlar/eposta-sablonlari/'.$t->id), ['name' => 'Yeni ad', 'subject' => 'Merhaba', 'body' => 'Metin'])->assertRedirect();
        $this->inOrg($this->a);
        $this->assertSame('Yeni ad', $t->fresh()->name);

        // Sablon, kayit sayfasindaki e-posta formunda listelenir
        $company = $this->company('Acme', 'uye');
        $this->as('uye')->get($this->url('/crm/sirketler/'.$company->id))->assertOk()->assertSee('Yeni ad');

        $this->as('sahip')->delete($this->url('/crm/ayarlar/eposta-sablonlari/'.$t->id))->assertRedirect();
        $this->inOrg($this->a);
        $this->assertSame(0, EmailTemplate::count());
    }

    public function test_sirket_ve_kisi_sayfasinda_firsatlar_listelenir(): void
    {
        $company = $this->company('Acme', 'sahip');
        $opp = $this->opp('Acme Projesi', 'sahip');
        $this->inOrg($this->a);
        $opp->update(['company_id' => $company->id]);

        $this->as('sahip')->get($this->url('/crm/sirketler/'.$company->id))->assertOk()->assertSee('Acme Projesi');
    }

    public function test_ana_sayfa_gorevlerimi_gosterir_ve_arama_gorev_bulur(): void
    {
        $this->task('Benim gorevim', 'uye', null, ['due_at' => now()->addDays(2)]);
        $this->task('Baskasinin gorevi', 'sahip', null, ['title' => 'Benim gizli']);

        $this->as('uye')->get($this->url('/crm'))->assertOk()->assertSee('Açık görevlerim')->assertSee('Benim gorevim');
        $this->as('uye')->get($this->url('/crm/hizli-ara?q=Benim'))->assertOk()->assertJsonCount(1, 'results')->assertJsonPath('results.0.group', 'Görev');
    }

    public function test_firma_izolasyonu(): void
    {
        $gorevB = $this->task('B gorevi', 'bsahip', $this->b);
        $companyB = $this->company('B Sirketi', 'bsahip', $this->b);

        // A firmasi alan adindan B'nin kayitlari gorunmez
        $this->as('sahip')->get($this->url('/crm/gorevler/'.$gorevB->id))->assertNotFound();
        $this->as('sahip')->get($this->url('/crm/gorevler'))->assertOk()->assertDontSee('B gorevi');
        $this->as('sahip')->post($this->url('/crm/aktiviteler'), ['related_type' => 'company', 'related_id' => $companyB->id, 'type' => 'note', 'subject' => 'X'])->assertNotFound();
        $this->as('sahip')->post($this->url('/crm/gorevler'), ['title' => 'X', 'status' => 'assigned', 'related_type' => 'company', 'related_id' => $companyB->id])->assertStatus(422);

        // Hatirlatma komutu firmalari karistirmaz
        Notification::fake();
        $this->inOrg($this->b);
        $gorevB->update(['remind_at' => now()->subMinute()]);
        Artisan::call('crm:gorev-hatirlat');
        Notification::assertSentToTimes($this->u['bsahip'], CrmNotification::class, 1);
        Notification::assertNotSentTo($this->u['sahip'], CrmNotification::class);
    }
}
