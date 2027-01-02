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
use Modules\Crm\Models\Announcement;
use Modules\Crm\Models\AnnouncementRead;
use Tests\TestCase;

/** CRM 4B: duyurular (yayın, yetki, okundu bilgisi, zamanlama, bildirim). */
class CrmAnnouncementTest extends TestCase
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

    private function announce(string $as = 'sahip', array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->as($as)->post($this->url('/crm/duyurular'), $data + ['title' => 'Bakım duyurusu', 'body' => 'Cumartesi kısa bir bakım var.']);
    }

    public function test_yonetici_duyuru_yayinlar_ve_bildirim_gider(): void
    {
        Notification::fake();
        $this->announce()->assertRedirect();

        Notification::assertSentTo($this->u['uye'], CrmNotification::class, fn ($n) => $n->title() === 'Yeni duyuru' && $n->body() === 'Bakım duyurusu' && str_starts_with($n->path(), '/crm/duyurular/'));
        Notification::assertSentTo($this->u['uye2'], CrmNotification::class);
        Notification::assertSentTo($this->u['gorur'], CrmNotification::class);
        Notification::assertNotSentTo($this->u['sahip'], CrmNotification::class);
        Notification::assertNotSentTo($this->u['bsahip'], CrmNotification::class);
    }

    public function test_yonetici_olmayan_duyuru_yonetemez(): void
    {
        $this->as('uye')->get($this->url('/crm/duyurular/yeni'))->assertForbidden();
        $this->announce('uye')->assertForbidden();
        $this->as('uye')->get($this->url('/crm/duyurular/yonetim'))->assertForbidden();
        $this->announce();
        $this->inOrg($this->a);
        $a = Announcement::firstOrFail();
        $this->as('uye')->put($this->url('/crm/duyurular/'.$a->id), ['title' => 'x', 'body' => 'y'])->assertForbidden();
        $this->as('uye')->delete($this->url('/crm/duyurular/'.$a->id))->assertForbidden();
        $this->assertSame('Bakım duyurusu', $a->fresh()->title);
    }

    public function test_okuyan_gorur_ve_okundu_isaretlenir(): void
    {
        $this->announce();
        $this->inOrg($this->a);
        $a = Announcement::firstOrFail();

        $this->as('uye')->get($this->url('/crm/duyurular'))->assertOk()->assertSee('Bakım duyurusu')->assertSee('Yeni');
        $this->as('uye')->get($this->url('/crm/duyurular/'.$a->id))->assertOk()->assertSee('Cumartesi kısa bir bakım var.');
        $this->as('uye')->get($this->url('/crm/duyurular/'.$a->id))->assertOk();
        $this->as('gorur')->get($this->url('/crm/duyurular/'.$a->id))->assertOk();

        $this->inOrg($this->a);
        $this->assertSame(2, AnnouncementRead::where('announcement_id', $a->id)->count());
        $this->as('sahip')->get($this->url('/crm/duyurular/yonetim'))->assertOk()->assertSee('Bakım duyurusu')->assertSee('2 / 4');
    }

    public function test_zamanlanmis_duyuru_gizli_ve_zamani_gelince_bildirilir(): void
    {
        Notification::fake();
        $when = now('Europe/Istanbul')->addDays(2)->format('Y-m-d\TH:i');
        $this->announce('sahip', ['publish_at' => $when, 'title' => 'Gelecek'])->assertRedirect();
        Notification::assertNothingSent();

        $this->inOrg($this->a);
        $a = Announcement::firstOrFail();
        $this->as('uye')->get($this->url('/crm/duyurular'))->assertOk()->assertDontSee('Gelecek');
        $this->as('uye')->get($this->url('/crm/duyurular/'.$a->id))->assertNotFound();
        $this->as('sahip')->get($this->url('/crm/duyurular/'.$a->id))->assertOk()->assertSee('Zamanlanmış');

        \Illuminate\Support\Carbon::setTestNow(now()->addDays(3));
        Artisan::call('crm:gorev-hatirlat');
        Notification::assertSentTo($this->u['uye'], CrmNotification::class, fn ($n) => $n->body() === 'Gelecek');
        Notification::assertSentToTimes($this->u['uye'], CrmNotification::class, 1);
        Artisan::call('crm:gorev-hatirlat');
        Notification::assertSentToTimes($this->u['uye'], CrmNotification::class, 1);
        $this->as('uye')->get($this->url('/crm/duyurular/'.$a->id))->assertOk();
        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_suresi_dolan_duyuru_kalkar(): void
    {
        $this->announce('sahip', ['publish_at' => now('Europe/Istanbul')->subDays(3)->format('Y-m-d\TH:i'), 'expires_at' => now('Europe/Istanbul')->subDay()->format('Y-m-d\TH:i'), 'title' => 'Eski']);
        $this->inOrg($this->a);
        $a = Announcement::firstOrFail();
        $this->as('uye')->get($this->url('/crm/duyurular'))->assertDontSee('Eski');
        $this->as('uye')->get($this->url('/crm/duyurular/'.$a->id))->assertNotFound();
        $this->as('sahip')->get($this->url('/crm/duyurular/yonetim'))->assertSee('Süresi doldu');
    }

    public function test_tarihler_istanbul_saatiyle_kaydedilir_ve_dogrulanir(): void
    {
        $this->announce('sahip', ['publish_at' => '2027-03-01T09:00', 'expires_at' => '2027-03-05T18:30']);
        $this->inOrg($this->a);
        $a = Announcement::firstOrFail();
        $this->assertSame('2027-03-01 06:00', $a->publish_at->format('Y-m-d H:i'));
        $this->assertSame('2027-03-05 15:30', $a->expires_at->format('Y-m-d H:i'));

        $this->announce('sahip', ['publish_at' => '2027-03-05T09:00', 'expires_at' => '2027-03-01T09:00', 'title' => 'Ters'])->assertSessionHasErrors('expires_at');
        $this->announce('sahip', ['title' => ''])->assertSessionHasErrors('title');
        $this->assertSame(1, Announcement::count());
    }

    public function test_duzenle_ve_sil(): void
    {
        Notification::fake();
        $this->announce();
        $this->inOrg($this->a);
        $a = Announcement::firstOrFail();

        $this->as('sahip')->get($this->url('/crm/duyurular/'.$a->id.'/duzenle'))->assertOk()->assertSee('Bakım duyurusu');
        $this->as('sahip')->put($this->url('/crm/duyurular/'.$a->id), ['title' => 'Yeni başlık', 'body' => 'Yeni içerik'])->assertRedirect();
        $this->assertSame('Yeni başlık', $a->fresh()->title);
        // Düzenleme ikinci bir bildirim üretmez
        Notification::assertSentToTimes($this->u['uye'], CrmNotification::class, 1);

        $this->as('sahip')->delete($this->url('/crm/duyurular/'.$a->id))->assertRedirect();
        $this->assertSame(0, Announcement::count());
        $this->assertTrue(\App\Core\Audit\Models\AuditLog::where('action', 'crm.announcement.deleted')->exists());
    }

    public function test_baska_firma_duyuruyu_goremez_ve_ana_sayfada_gorunur(): void
    {
        $this->announce();
        $this->inOrg($this->a);
        $a = Announcement::firstOrFail();

        $this->as('bsahip')->get($this->url('/crm/duyurular/'.$a->id, 'firmab'))->assertNotFound();
        $this->as('bsahip')->get($this->url('/crm/duyurular', 'firmab'))->assertOk()->assertDontSee('Bakım duyurusu');
        $this->as('uye')->get($this->url('/crm'))->assertOk()->assertSee('Son Duyurular')->assertSee('Bakım duyurusu');
        $this->as('bsahip')->get($this->url('/crm', 'firmab'))->assertOk()->assertDontSee('Son Duyurular');
    }
}
