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
use Modules\Hrm\Models\HrmAnnouncement;
use Modules\Hrm\Models\HrmAnnouncementRead;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Models\HrmRole;
use Modules\Hrm\Models\HrmRoleAssignment;
use Modules\Hrm\Models\HrmSetting;
use Tests\TestCase;

/** İK ana sayfa paneli: kişiye göre kartlar ve listeler, kapsam, kapalı modül, hassas veri yokluğu, A/B izolasyonu. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];
    private HrmEmployee $pers;
    private HrmEmployee $mudurKaydi;
    private int $typeId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 20]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 20]);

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
            'personel' => [$this->a, 'member', 'staff'],
            'diger' => [$this->a, 'member', 'staff'],
            'mudur' => [$this->a, 'member', 'staff'],
            'mudur2' => [$this->a, 'member', 'staff'],
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => $productRole]);
        }

        $this->as('sahip')->get($this->url('/ik/izin'))->assertOk();   // hazır roller ve izin türleri
        $this->as('bsahip')->get($this->url('/ik/izin', 'firmab'))->assertOk();

        $this->inA();
        $this->typeId = (int) HrmLeaveType::where('name', 'Ücretsiz izin')->value('id');

        $uretim = HrmDepartment::create(['name' => 'Üretim']);
        $satis = HrmDepartment::create(['name' => 'Satış']);
        $this->pers = HrmEmployee::create(['employee_number' => 'P1', 'first_name' => 'Pınar', 'last_name' => 'Personel', 'membership_id' => $this->m['personel']->id, 'department_id' => $uretim->id, 'hire_date' => '2020-01-15']);
        HrmEmployee::create(['employee_number' => 'P2', 'first_name' => 'Deniz', 'last_name' => 'Diğer', 'membership_id' => $this->m['diger']->id, 'department_id' => $satis->id, 'hire_date' => '2020-01-15']);
        $this->mudurKaydi = HrmEmployee::create(['employee_number' => 'P3', 'first_name' => 'Mehmet', 'last_name' => 'Müdür', 'membership_id' => $this->m['mudur']->id, 'department_id' => $uretim->id, 'hire_date' => '2020-01-15']);
        HrmEmployee::create(['employee_number' => 'P4', 'first_name' => 'Melis', 'last_name' => 'Müdür', 'membership_id' => $this->m['mudur2']->id, 'department_id' => $satis->id, 'hire_date' => '2020-01-15']);

        foreach (['mudur', 'mudur2'] as $user) {
            $role = HrmRole::create(['name' => 'Özel '.$user, 'scope' => 'department', 'permissions' => ['izin.view', 'izin.create', 'izin.approve']]);
            HrmRoleAssignment::create(['membership_id' => $this->m[$user]->id, 'hrm_role_id' => $role->id]);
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

    private function inA(): void
    {
        app(CurrentOrganization::class)->set($this->a);
    }

    private function leave(HrmEmployee $employee, string $status, ?string $start = null, ?string $end = null): HrmLeaveRequest
    {
        $this->inA();

        return HrmLeaveRequest::create([
            'employee_id' => $employee->id, 'leave_type_id' => $this->typeId,
            'start_date' => $start ?? today()->toDateString(), 'end_date' => $end ?? today()->toDateString(),
            'day_part' => 'full', 'days' => 1, 'status' => $status, 'reason' => 'Özel sebep',
        ]);
    }

    public function test_calisan_kendi_kartlarini_gorur_yonetim_kartlarini_gormez(): void
    {
        $this->as('personel')->get($this->url('/ik'))->assertOk()
            ->assertSee('Hoş Geldiniz, Personel Kişi')
            ->assertSee('Bekleyen Talebim')
            ->assertSee('Okunmamış Duyuru')
            ->assertDontSee('Aktif Personel')
            ->assertDontSee('Onay Bekleyen İzin')
            ->assertDontSee('Bugün İzinli');
    }

    public function test_bekleyen_talep_onaylayiciya_gorunur_acana_gorunmez(): void
    {
        $this->leave($this->pers, 'pending', '2027-03-02', '2027-03-03');

        $this->as('ik')->get($this->url('/ik'))->assertOk()
            ->assertSee('Onay Bekleyen İzin')->assertSeeInOrder(['Onay Bekleyen İzin', '>1<'], false)
            ->assertSee('Onayınızı Bekleyenler')->assertSee('Pınar Personel')->assertSee('02.03.2027');

        $this->as('personel')->get($this->url('/ik'))->assertOk()->assertDontSee('Onayınızı Bekleyenler')->assertDontSee('Onay Bekleyen İzin');
    }

    public function test_departman_yoneticisi_yalniz_kendi_departmaninin_taleplerini_gorur(): void
    {
        $this->leave($this->pers, 'pending', '2027-03-02', '2027-03-03');

        $this->as('mudur')->get($this->url('/ik'))->assertOk()->assertSee('Pınar Personel');
        $this->as('mudur2')->get($this->url('/ik'))->assertOk()->assertDontSee('Pınar Personel')->assertSeeInOrder(['Onay Bekleyen İzin', '>0<'], false);
    }

    public function test_yonetici_kendi_talebini_onay_bekleyenler_listesinde_gormez(): void
    {
        $this->leave($this->mudurKaydi, 'pending', '2027-03-02', '2027-03-03');

        $this->as('mudur')->get($this->url('/ik'))->assertOk()->assertDontSee('Onayınızı Bekleyenler');
    }

    public function test_bugun_izinli_olanlar_listelenir_izin_turu_ve_gerekce_gorunmez(): void
    {
        $this->leave($this->pers, 'approved');
        $this->leave($this->mudurKaydi, 'pending');     // onaysız olan sayılmaz

        $this->as('ik')->get($this->url('/ik'))->assertOk()
            ->assertSee('Bugün İzinli Olanlar')->assertSee('Pınar Personel')->assertSeeInOrder(['Bugün İzinli', '>1<'], false)
            ->assertDontSee('Ücretsiz izin')->assertDontSee('Özel sebep');
    }

    public function test_duyurular_listelenir_okunmayan_sayilir_okununca_duser(): void
    {
        $this->inA();
        $duyuru = HrmAnnouncement::create(['title' => 'Yıl Sonu Toplantısı', 'body' => 'Detaylar ektedir.', 'publish_at' => now()->subHour()]);
        HrmAnnouncement::create(['title' => 'Gelecek Duyuru', 'body' => 'x', 'publish_at' => now()->addDay()]);

        $this->as('personel')->get($this->url('/ik'))->assertOk()
            ->assertSee('Son Duyurular')->assertSee('Yıl Sonu Toplantısı')->assertDontSee('Gelecek Duyuru')
            ->assertSeeInOrder(['Okunmamış Duyuru', '>1<'], false);

        HrmAnnouncementRead::create(['announcement_id' => $duyuru->id, 'user_id' => $this->u['personel']->id]);

        $this->as('personel')->get($this->url('/ik'))->assertOk()->assertSeeInOrder(['Okunmamış Duyuru', '>0<'], false);
    }

    public function test_kapali_modulun_kartlari_gorunmez(): void
    {
        $this->leave($this->pers, 'pending', '2027-03-02', '2027-03-03');
        $this->inA();
        HrmSetting::firstOrFail()->update(['modules' => ['personel' => true, 'organizasyon' => true, 'izin' => false, 'bildirim' => true]]);
        app(HrmSettings::class)->forget();

        $this->as('ik')->get($this->url('/ik'))->assertOk()
            ->assertDontSee('Onay Bekleyen İzin')->assertDontSee('Bugün İzinli')->assertDontSee('Pınar Personel');
    }

    public function test_hesabi_personele_bagli_olmayan_yonetici_bilgi_mesaji_gorur_firma_sahibi_gormez(): void
    {
        $this->as('ik')->get($this->url('/ik'))->assertOk()->assertSee('henüz bir personel kaydına bağlı değil');
        $this->as('sahip')->get($this->url('/ik'))->assertOk()->assertDontSee('henüz bir personel kaydına bağlı değil');
    }

    public function test_hizli_butonlar_yetkiye_gore_gelir(): void
    {
        $this->as('personel')->get($this->url('/ik'))->assertOk()->assertSee('Yeni İzin Talebi')->assertDontSee('Yeni Personel')->assertDontSee('Yeni Duyuru');
        $this->as('sahip')->get($this->url('/ik'))->assertOk()->assertSee('Yeni Personel')->assertSee('Yeni Duyuru');
    }

    public function test_firma_b_paneli_firma_a_verisini_gostermez(): void
    {
        $this->leave($this->pers, 'approved');
        $this->leave($this->pers, 'pending', '2027-03-02', '2027-03-03');

        $this->as('bsahip')->get($this->url('/ik', 'firmab'))->assertOk()
            ->assertDontSee('Pınar Personel')->assertSeeInOrder(['Onay Bekleyen İzin', '>0<'], false);
    }

    public function test_hakkinda_sayfasi_surum_ve_telif_gosterir_alt_bilgi_her_sayfada_olur(): void
    {
        $version = \Modules\Hrm\Support\Catalog::VERSION;

        $this->as('personel')->get($this->url('/ik/hakkinda'))->assertOk()
            ->assertSee('Webtymize HRM')->assertSee($version)->assertSee('Webtymize Digital')->assertSee('Personel')
            ->assertDontSee('Neler Sunar')->assertSee('img/webtymize-w.png', false);

        $this->as('personel')->get($this->url('/ik'))->assertOk()
            ->assertSee('Tüm hakları saklıdır.')->assertSee('Hakkında')->assertSee('Ana Sayfa')->assertDontSee('İK Ana Sayfa');
    }
}
