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
use Modules\Hrm\Models\HrmAnnouncement;
use Modules\Hrm\Models\HrmAnnouncementRead;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Models\HrmSetting;
use Modules\Hrm\Notifications\Announced;
use Modules\Hrm\Notifications\LeaveDecided;
use Tests\TestCase;

/** Modül 13 - Bildirim ve Duyuru: hedefleme, zamanlama, okundu bilgisi, bildirim gönderimi, yetki ve A/B izolasyonu. */
class AnnouncementTest extends TestCase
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
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'izin' => true, 'bildirim' => true], 'features' => []]);
        }

        app(CurrentOrganization::class)->clear();

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'ik' => [$this->a, 'member', 'manager'],
            'ayse' => [$this->a, 'member', 'staff'],     // Yazılım departmanı
            'mehmet' => [$this->a, 'member', 'staff'],   // Satış departmanı
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => $productRole]);
        }

        $this->as('sahip')->get($this->url('/ik/duyuru'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/duyuru', 'firmab'))->assertOk();

        $this->inA();
        $this->yazilim = HrmDepartment::create(['name' => 'Yazılım']);
        $this->satis = HrmDepartment::create(['name' => 'Satış']);
        HrmEmployee::create(['employee_number' => 'N1', 'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'department_id' => $this->yazilim->id, 'membership_id' => $this->m['ayse']->id]);
        HrmEmployee::create(['employee_number' => 'N2', 'first_name' => 'Mehmet', 'last_name' => 'Demir', 'department_id' => $this->satis->id, 'membership_id' => $this->m['mehmet']->id]);
    }

    private HrmDepartment $yazilim;
    private HrmDepartment $satis;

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

    private function ann(string $title, array $extra = []): HrmAnnouncement
    {
        return HrmAnnouncement::create(array_merge(['title' => $title, 'body' => 'İçerik '.$title, 'publish_at' => now()->subHour()], $extra));
    }

    public function test_yayindaki_duyuru_gorunur_zamanlanmis_ve_suresi_dolmus_gorunmez(): void
    {
        $this->inA();
        $this->ann('Herkese açık');
        $this->ann('Gelecek duyuru', ['publish_at' => now()->addDay()]);
        $this->ann('Eski duyuru', ['expires_at' => now()->subMinute()]);

        $this->as('ayse')->get($this->url('/ik/duyuru'))->assertOk()->assertSee('Herkese açık')->assertDontSee('Gelecek duyuru')->assertDontSee('Eski duyuru');
    }

    public function test_departmana_ozel_duyuru_yalniz_o_departmana_gorunur(): void
    {
        $this->inA();
        $d = $this->ann('Yazılım ekibine', ['department_id' => $this->yazilim->id]);

        $this->as('ayse')->get($this->url('/ik/duyuru'))->assertSee('Yazılım ekibine');
        $this->as('mehmet')->get($this->url('/ik/duyuru'))->assertDontSee('Yazılım ekibine');
        $this->as('mehmet')->get($this->url("/ik/duyuru/{$d->id}"))->assertNotFound();
        $this->as('mehmet')->get($this->url("/ik/duyuru/{$d->id}/gorsel"))->assertNotFound();
    }

    public function test_okundu_bilgisi_kaydedilir(): void
    {
        $this->inA();
        $a = $this->ann('Okunacak');

        $this->as('ayse')->get($this->url('/ik/duyuru'))->assertSee('Yeni');
        $this->as('ayse')->get($this->url("/ik/duyuru/{$a->id}"))->assertOk()->assertSee('İçerik Okunacak');
        $this->as('ayse')->get($this->url("/ik/duyuru/{$a->id}"))->assertOk();   // ikinci kez çift kayıt açmaz

        $this->inA();
        $this->assertSame(1, HrmAnnouncementRead::where('announcement_id', $a->id)->count());
        $this->as('ayse')->get($this->url('/ik/duyuru'))->assertDontSee('Yeni');
        $this->as('mehmet')->get($this->url('/ik/duyuru'))->assertSee('Yeni');
        $this->as('ik')->get($this->url('/ik/duyuru/yonet'))->assertOk()->assertSee('Okunacak');
    }

    public function test_yonetim_yetkisi_olmayan_duyuru_olusturamaz(): void
    {
        $this->as('ayse')->get($this->url('/ik/duyuru/yonet'))->assertForbidden();
        $this->as('ayse')->get($this->url('/ik/duyuru/yeni'))->assertForbidden();
        $this->as('ayse')->post($this->url('/ik/duyuru'), ['title' => 'Hile', 'body' => 'x'])->assertForbidden();
        $this->inA();
        $this->assertSame(0, HrmAnnouncement::count());
    }

    public function test_duyuru_olustur_hedef_kitleye_bildirim_gider_gonderen_haric(): void
    {
        Notification::fake();
        $this->inA();

        $this->as('ik')->post($this->url('/ik/duyuru'), ['title' => 'Yazılım toplantısı', 'body' => 'Yarın 10:00', 'department_id' => $this->yazilim->id])->assertRedirect();

        $this->inA();
        $a = HrmAnnouncement::firstOrFail();
        $this->assertSame($this->yazilim->id, $a->department_id);
        Notification::assertSentTo($this->u['ayse'], Announced::class);
        Notification::assertNotSentTo($this->u['mehmet'], Announced::class);
        Notification::assertNotSentTo($this->u['ik'], Announced::class);
    }

    public function test_zamanlanmis_duyuru_hemen_bildirim_gondermez(): void
    {
        Notification::fake();
        $this->inA();

        $this->as('ik')->post($this->url('/ik/duyuru'), ['title' => 'Sonra', 'body' => 'x', 'publish_at' => now()->addDays(2)->format('Y-m-d\TH:i')])->assertRedirect();

        Notification::assertNothingSent();
    }

    public function test_dogrulama_ve_baska_firma_departmani_reddedilir(): void
    {
        $this->inB();
        $bd = HrmDepartment::create(['name' => 'B Departmanı']);

        $this->as('ik')->post($this->url('/ik/duyuru'), ['title' => '', 'body' => ''])->assertSessionHasErrors(['title', 'body']);
        $this->as('ik')->post($this->url('/ik/duyuru'), ['title' => 'X', 'body' => 'Y', 'department_id' => $bd->id])->assertSessionHasErrors('department_id');
        $this->as('ik')->post($this->url('/ik/duyuru'), ['title' => 'X', 'body' => 'Y', 'publish_at' => '2027-01-10T10:00', 'expires_at' => '2027-01-09T10:00'])->assertSessionHasErrors('expires_at');
    }

    public function test_gorsel_yukle_ve_yalniz_gorebilene_servis_edilir(): void
    {
        $this->inA();
        $this->as('ik')->post($this->url('/ik/duyuru'), ['title' => 'Resimli', 'body' => 'x', 'department_id' => $this->yazilim->id, 'image' => UploadedFile::fake()->image('a.png', 50, 50)])->assertRedirect();

        $this->inA();
        $a = HrmAnnouncement::firstOrFail();
        $this->assertNotNull($a->image_file_id);

        $this->as('ayse')->get($this->url("/ik/duyuru/{$a->id}/gorsel"))->assertOk();
        $this->as('mehmet')->get($this->url("/ik/duyuru/{$a->id}/gorsel"))->assertNotFound();

        $this->as('ik')->post($this->url('/ik/duyuru'), ['title' => 'Kötü', 'body' => 'x', 'image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasErrors('image');
    }

    public function test_duzenle_ve_sil(): void
    {
        $this->inA();
        $a = $this->ann('İlk başlık');

        $this->as('ik')->put($this->url("/ik/duyuru/{$a->id}"), ['title' => 'Yeni başlık', 'body' => 'Yeni içerik'])->assertRedirect();
        $this->inA();
        $this->assertSame('Yeni başlık', $a->fresh()->title);

        $this->as('ik')->delete($this->url("/ik/duyuru/{$a->id}"))->assertRedirect();
        $this->inA();
        $this->assertSame(0, HrmAnnouncement::count());
    }

    public function test_duyuru_ozelligi_kapaliyken_404(): void
    {
        $this->inA();
        $row = HrmSetting::first();
        $row->update(['features' => ['bildirim.duyuru' => false]]);

        $this->as('sahip')->get($this->url('/ik/duyuru'))->assertNotFound();
    }

    public function test_izin_karari_talebi_acana_bildirim_gonderir(): void
    {
        Notification::fake();
        $this->as('sahip')->get($this->url('/ik/izin'))->assertOk();   // hazır izin türleri

        $this->inA();
        $employee = HrmEmployee::where('employee_number', 'N1')->firstOrFail();
        $type = HrmLeaveType::where('name', 'Ücretsiz izin')->firstOrFail();
        $req = HrmLeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => '2027-03-02', 'end_date' => '2027-03-02', 'days' => 1, 'status' => 'pending', 'requested_by_user_id' => $this->u['ayse']->id]);

        $this->as('ik')->post($this->url("/ik/izin/talepler/{$req->id}/onayla"))->assertRedirect();

        Notification::assertSentTo($this->u['ayse'], LeaveDecided::class);
    }

    public function test_firma_b_duyurusu_a_dan_gorunmez(): void
    {
        $this->inB();
        $b = $this->ann('B firması gizli duyurusu');

        $this->inA();
        $this->as('ayse')->get($this->url('/ik/duyuru'))->assertDontSee('B firması gizli');
        $this->as('ayse')->get($this->url("/ik/duyuru/{$b->id}"))->assertNotFound();
        $this->as('ik')->get($this->url("/ik/duyuru/{$b->id}/duzenle"))->assertNotFound();
        $this->as('ik')->put($this->url("/ik/duyuru/{$b->id}"), ['title' => 'Ele geçirildi', 'body' => 'x'])->assertNotFound();
        $this->as('ik')->delete($this->url("/ik/duyuru/{$b->id}"))->assertNotFound();

        $this->inB();
        $this->assertSame('B firması gizli duyurusu', $b->fresh()->title);
    }

    public function test_eski_bildirim_adresi_duyuru_adresine_yonlenir(): void
    {
        $this->as('sahip')->get($this->url('/ik/bildirim'))->assertRedirect('/ik/duyuru');
        $this->as('sahip')->get($this->url('/ik/bildirim/yonet'))->assertRedirect('/ik/duyuru/yonet');
    }
}
