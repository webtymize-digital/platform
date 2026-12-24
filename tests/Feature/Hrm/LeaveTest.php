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
use Modules\Hrm\Models\HrmAbsence;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmHoliday;
use Modules\Hrm\Models\HrmLeaveBalance;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Models\HrmRole;
use Modules\Hrm\Models\HrmRoleAssignment;
use Modules\Hrm\Models\HrmSetting;
use Modules\Hrm\Support\LeaveCalculator;
use Tests\TestCase;

/** Modül 3 - İzin ve Devamsızlık: türler, bakiye, talep/onay akışı, kapsam, takvim, tatiller, devamsızlık ve A/B izolasyonu. */
class LeaveTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 10]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 10]);

        foreach ([$this->a, $this->b] as $org) {
            app(CurrentOrganization::class)->clear();   // her firma kendi bağlamında yazılır
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'hrm', 'starts_at' => now()->subDay()->toDateString()]);
            app(CurrentOrganization::class)->set($org);
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'izin' => true], 'features' => []]);
        }

        app(CurrentOrganization::class)->clear();   // kullanıcı ve üyelikler iki firmaya da yazılacak

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'ik' => [$this->a, 'member', 'manager'],        // İK yöneticisi (ürün rolünden)
            'mudur' => [$this->a, 'member', 'staff'],       // özel rol atanacak
            'personel' => [$this->a, 'member', 'staff'],    // Personel rolü (kendi kapsamı)
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => $productRole]);
        }

        // İlk ziyaret: hazır roller ve hazır izin türleri oluşur
        $this->as('sahip')->get($this->url('/ik/izin'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/izin', 'firmab'))->assertOk();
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

    private function emp(array $attrs = []): HrmEmployee
    {
        static $n = 0;
        $n++;

        return HrmEmployee::create($attrs + ['employee_number' => 'L'.$n, 'first_name' => 'Ad'.$n, 'last_name' => 'Soyad'.$n]);
    }

    private function typeId(string $name): int
    {
        return (int) HrmLeaveType::where('name', $name)->value('id');
    }

    private function req(int $employeeId, int $typeId, string $start, string $end, string $status = 'pending', float $days = 1): HrmLeaveRequest
    {
        return HrmLeaveRequest::create(['employee_id' => $employeeId, 'leave_type_id' => $typeId, 'start_date' => $start, 'end_date' => $end, 'days' => $days, 'status' => $status]);
    }

    private function giveRole(string $user, string $name, string $scope, array $permissions): HrmRole
    {
        $this->inA();
        $role = HrmRole::create(['name' => $name, 'scope' => $scope, 'permissions' => $permissions]);
        HrmRoleAssignment::create(['membership_id' => $this->m[$user]->id, 'hrm_role_id' => $role->id]);

        return $role;
    }

    private function setFeature(Organization $org, string $key, bool $on): void
    {
        app(CurrentOrganization::class)->set($org);
        $row = HrmSetting::first();
        $row->update(['features' => array_merge($row->features ?? [], [$key => $on])]);
    }

    // ── Hazır türler, gün hesabı, kıdem kuralı ──

    public function test_hazir_izin_turleri_bir_kez_olusur(): void
    {
        $this->inA();
        $this->assertSame(7, HrmLeaveType::count());
        $this->assertSame('seniority', HrmLeaveType::where('name', 'Yıllık izin')->value('accrual'));

        $this->as('sahip')->get($this->url('/ik/izin'))->assertOk();
        $this->inA();
        $this->assertSame(7, HrmLeaveType::count());

        HrmLeaveType::where('name', 'Ücretsiz izin')->delete();
        $this->as('sahip')->get($this->url('/ik/izin'))->assertOk();
        $this->inA();
        $this->assertSame(6, HrmLeaveType::count());   // silinen tür geri gelmez
    }

    public function test_gun_hesabi_hafta_sonu_ve_resmi_tatili_saymaz(): void
    {
        $this->inA();
        $this->assertSame(5, LeaveCalculator::workingDays(Carbon::parse('2027-01-11'), Carbon::parse('2027-01-17')));
        $this->assertSame(0, LeaveCalculator::workingDays(Carbon::parse('2027-01-09'), Carbon::parse('2027-01-10')));

        HrmHoliday::create(['date' => '2027-01-06', 'name' => 'Deneme tatili']);
        $this->assertSame(4, LeaveCalculator::workingDays(Carbon::parse('2027-01-04'), Carbon::parse('2027-01-10')));
    }

    public function test_kidem_kurali_basamaklari(): void
    {
        $this->inA();
        $type = HrmLeaveType::where('name', 'Yıllık izin')->firstOrFail();
        $days = fn (?string $hire) => LeaveCalculator::defaultEntitlement(new HrmEmployee(['hire_date' => $hire]), $type, 2027);

        $this->assertSame(0.0, $days(null));
        $this->assertSame(0.0, $days('2027-02-01'));      // henüz 1 yıl dolmadı
        $this->assertSame(14.0, $days('2026-03-01'));     // 1 yıl
        $this->assertSame(14.0, $days('2023-01-01'));     // 4 yıl
        $this->assertSame(20.0, $days('2022-06-01'));     // 5 yıl
        $this->assertSame(26.0, $days('2012-01-01'));     // 15 yıl
    }

    // ── Talep, onay, bakiye ──

    public function test_talep_onaylanir_bakiye_duser_iptalde_geri_gelir(): void
    {
        $this->inA();
        $dept = HrmDepartment::create(['name' => 'Yazılım']);
        $e = $this->emp(['department_id' => $dept->id, 'hire_date' => '2020-01-15', 'membership_id' => $this->m['personel']->id]);
        $yillik = $this->typeId('Yıllık izin');

        $this->as('personel')->post($this->url('/ik/izin'), ['employee_id' => $e->id, 'leave_type_id' => $yillik, 'start_date' => '2027-01-04', 'end_date' => '2027-01-08', 'reason' => 'Tatil'])->assertRedirect();

        $this->inA();
        $leave = HrmLeaveRequest::firstOrFail();
        $this->assertSame('pending', $leave->status);
        $this->assertSame(5.0, $leave->days);
        $this->assertSame($this->u['personel']->id, (int) $leave->requested_by_user_id);

        $s = fn () => LeaveCalculator::summary(collect([$e]), collect([HrmLeaveType::find($yillik)]), 2027)[$e->id][$yillik];
        $this->assertSame(20.0, $s()['entitled']);
        $this->assertSame(20.0, $s()['remaining']);   // bekleyen talep kalanı düşürmez, ayrı gösterilir
        $this->assertSame(5.0, $s()['pending']);

        // Personel rolünün onay yetkisi yok
        $this->as('personel')->post($this->url('/ik/izin/talepler/'.$leave->id.'/onayla'))->assertForbidden();

        $this->as('ik')->post($this->url('/ik/izin/talepler/'.$leave->id.'/onayla'))->assertRedirect();
        $this->inA();
        $leave->refresh();
        $this->assertSame('approved', $leave->status);
        $this->assertSame($this->u['ik']->id, (int) $leave->decided_by_user_id);
        $this->assertSame(15.0, $s()['remaining']);
        $this->assertSame(5.0, $s()['used']);

        $this->as('ik')->post($this->url('/ik/izin/talepler/'.$leave->id.'/iptal'))->assertRedirect();
        $this->inA();
        $this->assertSame('cancelled', $leave->fresh()->status);
        $this->assertSame(20.0, $s()['remaining']);

        $this->assertGreaterThanOrEqual(3, \Illuminate\Support\Facades\DB::table('audit_logs')->where('organization_id', $this->a->id)->where('action', 'hrm.leave_changed')->count());
    }

    public function test_yetersiz_bakiye_ve_bekleyenler_de_sayilir(): void
    {
        $this->inA();
        $e = $this->emp(['hire_date' => '2026-03-01']);   // 2027'de 14 gün
        $yillik = $this->typeId('Yıllık izin');

        $this->as('ik')->post($this->url('/ik/izin'), ['employee_id' => $e->id, 'leave_type_id' => $yillik, 'start_date' => '2027-01-04', 'end_date' => '2027-01-22'])->assertSessionHasErrors('leave_type_id');   // 15 gün
        $this->as('ik')->post($this->url('/ik/izin'), ['employee_id' => $e->id, 'leave_type_id' => $yillik, 'start_date' => '2027-01-04', 'end_date' => '2027-01-21'])->assertRedirect();                   // 14 gün
        $this->as('ik')->post($this->url('/ik/izin'), ['employee_id' => $e->id, 'leave_type_id' => $yillik, 'start_date' => '2027-02-01', 'end_date' => '2027-02-01'])->assertSessionHasErrors('leave_type_id');   // bekleyen 14 + 1

        // Sınırsız türde bakiye kontrolü yok
        $this->as('ik')->post($this->url('/ik/izin'), ['employee_id' => $e->id, 'leave_type_id' => $this->typeId('Raporlu (hastalık) izin'), 'start_date' => '2027-02-01', 'end_date' => '2027-02-12'])->assertRedirect();

        $this->inA();
        $this->assertSame(2, HrmLeaveRequest::count());
    }

    public function test_elle_hak_kurali_gecersiz_kilar_bos_birakinca_kalkar(): void
    {
        $this->inA();
        $e = $this->emp(['hire_date' => '2020-01-15']);
        $yillik = $this->typeId('Yıllık izin');
        $get = fn () => LeaveCalculator::summary(collect([$e]), collect([HrmLeaveType::find($yillik)]), 2027)[$e->id][$yillik];

        $this->as('ik')->put($this->url('/ik/izin/bakiyeler/'.$e->id.'?yil=2027'), ['entitled' => [$yillik => '25']])->assertRedirect();
        $this->inA();
        $this->assertSame(25.0, $get()['entitled']);
        $this->assertTrue($get()['manual']);

        $this->as('ik')->put($this->url('/ik/izin/bakiyeler/'.$e->id.'?yil=2027'), ['entitled' => [$yillik => '']])->assertRedirect();
        $this->inA();
        $this->assertSame(20.0, $get()['entitled']);
        $this->assertSame(0, HrmLeaveBalance::count());

        // Sınırsız tür için hak ayarlanamaz
        $this->as('ik')->put($this->url('/ik/izin/bakiyeler/'.$e->id), ['entitled' => [$this->typeId('Mazeret izni') => '5']])->assertSessionHasErrors('entitled');
        $this->as('personel')->put($this->url('/ik/izin/bakiyeler/'.$e->id), ['entitled' => [$yillik => '99']])->assertForbidden();
    }

    public function test_cakisma_yil_siniri_hafta_sonu_ve_yarim_gun_kurallari(): void
    {
        $this->inA();
        $e = $this->emp(['hire_date' => '2015-01-01']);
        $raporlu = $this->typeId('Raporlu (hastalık) izin');
        $post = fn (array $d) => $this->as('ik')->post($this->url('/ik/izin'), ['employee_id' => $e->id, 'leave_type_id' => $raporlu] + $d);

        $post(['start_date' => '2027-03-01', 'end_date' => '2027-03-03'])->assertRedirect();
        $post(['start_date' => '2027-03-03', 'end_date' => '2027-03-05'])->assertSessionHasErrors('start_date');          // çakışma
        $post(['start_date' => '2027-12-30', 'end_date' => '2028-01-04'])->assertSessionHasErrors('end_date');            // yıl sonunu aşıyor
        $post(['start_date' => '2027-01-09', 'end_date' => '2027-01-10'])->assertSessionHasErrors('start_date');          // yalnızca hafta sonu
        $post(['start_date' => '2027-04-05', 'end_date' => '2027-04-02'])->assertSessionHasErrors('end_date');            // bitiş başlangıçtan önce

        $post(['start_date' => '2027-05-03', 'end_date' => '2027-05-03', 'day_part' => 'morning'])->assertRedirect();
        $post(['start_date' => '2027-06-01', 'end_date' => '2027-06-02', 'day_part' => 'morning'])->assertSessionHasErrors('day_part');   // yarım gün tek gün olmalı

        $this->inA();
        $this->assertSame(0.5, HrmLeaveRequest::where('start_date', '2027-05-03')->firstOrFail()->days);
        $this->assertSame(2, HrmLeaveRequest::count());

        $this->setFeature($this->a, 'izin.saatlik', false);
        $post(['start_date' => '2027-07-05', 'end_date' => '2027-07-05', 'day_part' => 'afternoon'])->assertSessionHasErrors('day_part');
    }

    public function test_saatli_izin_gun_karsiligi_hesaplanir_ve_saatler_dogrulanir(): void
    {
        $this->inA();
        $e = $this->emp(['hire_date' => '2015-01-01']);
        $mazeret = $this->typeId('Mazeret izni');
        $post = fn (array $d) => $this->as('ik')->post($this->url('/ik/izin'), array_merge(['employee_id' => $e->id, 'leave_type_id' => $mazeret, 'start_date' => '2027-08-03', 'end_date' => '2027-08-03', 'day_part' => 'hours'], $d));

        $post(['start_time' => '13:00', 'end_time' => '15:00'])->assertRedirect();
        $post(['start_date' => '2027-08-04', 'end_date' => '2027-08-04', 'start_time' => '09:00', 'end_time' => '14:00'])->assertRedirect();   // 5 saat
        $post(['start_date' => '2027-08-05', 'end_date' => '2027-08-05', 'start_time' => '15:00', 'end_time' => '14:00'])->assertSessionHasErrors('end_time');   // bitiş başlangıçtan önce
        $post(['start_date' => '2027-08-06', 'end_date' => '2027-08-06'])->assertSessionHasErrors('start_time');                                              // saat yok
        $post(['start_date' => '2027-08-09', 'end_date' => '2027-08-10', 'start_time' => '09:00', 'end_time' => '10:00'])->assertSessionHasErrors('day_part');   // saatli izin tek gün olmalı

        $this->inA();
        $two = HrmLeaveRequest::where('start_date', '2027-08-03')->firstOrFail();
        $this->assertSame(0.25, $two->days);
        $this->assertSame('13:00-15:00', $two->timeRange());
        $this->assertSame(0.63, HrmLeaveRequest::where('start_date', '2027-08-04')->firstOrFail()->days);   // 5/8 gün
        $this->assertSame(2, HrmLeaveRequest::count());
        $this->assertSame('0,63', LeaveCalculator::fmt(0.63));
        $this->assertSame('2,5', LeaveCalculator::fmt(2.5));
        $this->assertSame('1', LeaveCalculator::fmt(1.0));

        $this->as('ik')->get($this->url('/ik/izin'))->assertOk()->assertSee('13:00-15:00');
    }

    public function test_ret_gerekce_ister_sonuclanan_talep_tekrar_islenmez(): void
    {
        $this->inA();
        $e = $this->emp(['hire_date' => '2015-01-01']);
        $leave = $this->req($e->id, $this->typeId('Mazeret izni'), '2027-03-01', '2027-03-01');

        $this->as('ik')->post($this->url('/ik/izin/talepler/'.$leave->id.'/reddet'))->assertSessionHasErrors('decision_note');
        $this->as('ik')->post($this->url('/ik/izin/talepler/'.$leave->id.'/reddet'), ['decision_note' => 'Yoğun dönem'])->assertRedirect();

        $this->inA();
        $this->assertSame('rejected', $leave->fresh()->status);
        $this->assertSame('Yoğun dönem', $leave->fresh()->decision_note);

        $this->as('ik')->post($this->url('/ik/izin/talepler/'.$leave->id.'/onayla'))->assertSessionHasErrors('leave');
        $this->as('ik')->post($this->url('/ik/izin/talepler/'.$leave->id.'/iptal'))->assertSessionHasErrors('leave');
        $this->inA();
        $this->assertSame('rejected', $leave->fresh()->status);
    }

    public function test_kendi_talebini_yalnizca_yonetici_onaylar(): void
    {
        $this->inA();
        $dept = HrmDepartment::create(['name' => 'Satış']);
        $me = $this->emp(['department_id' => $dept->id, 'hire_date' => '2015-01-01', 'membership_id' => $this->m['mudur']->id]);
        $this->giveRole('mudur', 'Dept müdürü', 'department', ['izin.view', 'izin.create', 'izin.approve']);
        $mine = $this->req($me->id, $this->typeId('Mazeret izni'), '2027-03-01', '2027-03-01');

        $this->as('mudur')->post($this->url('/ik/izin/talepler/'.$mine->id.'/onayla'))->assertSessionHasErrors('leave');
        $this->inA();
        $this->assertSame('pending', $mine->fresh()->status);

        // İşletme yöneticisi (admin) kendi talebini onaylayabilir
        $owner = $this->emp(['hire_date' => '2015-01-01', 'membership_id' => $this->m['sahip']->id]);
        $own = $this->req($owner->id, $this->typeId('Mazeret izni'), '2027-03-02', '2027-03-02');
        $this->as('sahip')->post($this->url('/ik/izin/talepler/'.$own->id.'/onayla'))->assertRedirect();
        $this->inA();
        $this->assertSame('approved', $own->fresh()->status);
    }

    // ── Kapsam ve yetkiler ──

    public function test_departman_kapsami_yalnizca_kendi_departmaninin_taleplerini_gorur_onaylar(): void
    {
        $this->inA();
        $d1 = HrmDepartment::create(['name' => 'Yazılım']);
        $d2 = HrmDepartment::create(['name' => 'Satış']);
        $me = $this->emp(['department_id' => $d1->id, 'membership_id' => $this->m['mudur']->id, 'first_name' => 'Müdür', 'last_name' => 'Ben']);
        $ekip = $this->emp(['department_id' => $d1->id, 'first_name' => 'Ekip', 'last_name' => 'Üyesi']);
        $baska = $this->emp(['department_id' => $d2->id, 'first_name' => 'Başka', 'last_name' => 'Bölüm']);
        $t = $this->typeId('Mazeret izni');
        $r1 = $this->req($ekip->id, $t, '2027-03-01', '2027-03-01');
        $r2 = $this->req($baska->id, $t, '2027-03-02', '2027-03-02');
        $this->giveRole('mudur', 'Dept müdürü', 'department', ['izin.view', 'izin.approve']);

        $this->as('mudur')->get($this->url('/ik/izin'))->assertOk()->assertSee('Ekip Üyesi')->assertDontSee('Başka Bölüm');
        $this->as('mudur')->post($this->url('/ik/izin/talepler/'.$r2->id.'/onayla'))->assertNotFound();
        $this->as('mudur')->post($this->url('/ik/izin/talepler/'.$r2->id.'/reddet'), ['decision_note' => 'x'])->assertNotFound();
        $this->as('mudur')->post($this->url('/ik/izin/talepler/'.$r1->id.'/onayla'))->assertRedirect();

        $this->inA();
        $this->assertSame('pending', $r2->fresh()->status);
        $this->assertSame('approved', $r1->fresh()->status);

        // Takvim ve bakiyeler de kapsamla sınırlı
        $this->req($baska->id, $t, '2027-03-09', '2027-03-09', 'approved');
        $this->as('mudur')->get($this->url('/ik/izin/takvim?ay=2027-03'))->assertOk()->assertSee('Ekip Üyesi')->assertDontSee('Başka Bölüm');
    }

    public function test_personel_yalnizca_kendi_adina_talep_acar_baskasinin_talebini_goremez_iptal_edemez(): void
    {
        $this->inA();
        $ben = $this->emp(['membership_id' => $this->m['personel']->id, 'hire_date' => '2015-01-01', 'first_name' => 'Kendi', 'last_name' => 'Kaydım']);
        $baska = $this->emp(['first_name' => 'Başka', 'last_name' => 'Kişi', 'hire_date' => '2015-01-01']);
        $t = $this->typeId('Mazeret izni');
        $other = $this->req($baska->id, $t, '2027-03-01', '2027-03-01');

        $this->as('personel')->get($this->url('/ik/izin'))->assertOk()->assertDontSee('Başka Kişi');
        $this->as('personel')->post($this->url('/ik/izin'), ['employee_id' => $baska->id, 'leave_type_id' => $t, 'start_date' => '2027-04-05', 'end_date' => '2027-04-05'])->assertSessionHasErrors('employee_id');
        $this->as('personel')->post($this->url('/ik/izin/talepler/'.$other->id.'/iptal'))->assertNotFound();

        $this->as('personel')->post($this->url('/ik/izin'), ['employee_id' => $ben->id, 'leave_type_id' => $t, 'start_date' => '2027-04-05', 'end_date' => '2027-04-05'])->assertRedirect();
        $this->inA();
        $mine = HrmLeaveRequest::where('employee_id', $ben->id)->firstOrFail();

        $this->as('personel')->post($this->url('/ik/izin/talepler/'.$mine->id.'/iptal'))->assertRedirect();
        $this->inA();
        $this->assertSame('cancelled', $mine->fresh()->status);

        // Yönetim sayfaları personel için kapalı
        $this->as('personel')->get($this->url('/ik/izin/turler'))->assertForbidden();
        $this->as('personel')->post($this->url('/ik/izin/tatiller'), ['date' => '2027-05-05', 'name' => 'X'])->assertForbidden();
        $this->as('personel')->post($this->url('/ik/izin/devamsizlik'), ['employee_id' => $ben->id, 'date' => '2027-05-05', 'kind' => 'gec'])->assertForbidden();
    }

    public function test_goruntuleme_yetkisi_olmayan_ve_kapali_modul(): void
    {
        $this->giveRole('mudur', 'Sadece personel', 'all', ['personel.view']);
        $this->as('mudur')->get($this->url('/ik/izin'))->assertForbidden();

        app(CurrentOrganization::class)->set($this->a);
        $row = HrmSetting::first();
        $row->update(['modules' => ['personel' => true, 'organizasyon' => true]]);
        $this->as('sahip')->get($this->url('/ik/izin'))->assertNotFound();

        // Modül kapanınca kayıtlar silinmez
        $this->inA();
        $this->assertSame(7, HrmLeaveType::count());
    }

    // ── Takvim, çakışma uyarısı ──

    public function test_takvim_ve_ayni_departman_cakisma_uyarisi(): void
    {
        $this->inA();
        $dept = HrmDepartment::create(['name' => 'Yazılım']);
        $e1 = $this->emp(['department_id' => $dept->id, 'first_name' => 'Birinci', 'last_name' => 'Kişi', 'hire_date' => '2015-01-01']);
        $e2 = $this->emp(['department_id' => $dept->id, 'first_name' => 'İkinci', 'last_name' => 'Kişi', 'hire_date' => '2015-01-01']);
        $t = $this->typeId('Mazeret izni');
        $this->req($e1->id, $t, '2027-03-01', '2027-03-03', 'approved', 3);

        $this->as('ik')->post($this->url('/ik/izin'), ['employee_id' => $e2->id, 'leave_type_id' => $t, 'start_date' => '2027-03-02', 'end_date' => '2027-03-02'])
            ->assertRedirect()
            ->assertSessionHas('status', fn ($v) => str_contains($v, 'çakışan'));

        $this->as('ik')->get($this->url('/ik/izin/takvim?ay=2027-03'))->assertOk()->assertSee('Birinci Kişi')->assertSee('İkinci Kişi');
        $this->as('ik')->get($this->url('/ik/izin/takvim?ay=2027-04'))->assertOk()->assertSee('Bu ayda izinli kimse yok.');
        $this->as('ik')->get($this->url('/ik/izin/takvim?ay=gecersiz'))->assertOk();

        $this->setFeature($this->a, 'izin.takvim', false);
        $this->as('ik')->get($this->url('/ik/izin/takvim'))->assertNotFound();
    }

    // ── İzin türleri ──

    public function test_izin_turu_ekle_duzenle_pasif_sil(): void
    {
        $this->as('ik')->post($this->url('/ik/izin/turler'), ['name' => 'Çalışma öncesi izin', 'accrual' => 'fixed', 'annual_days' => '2', 'is_paid' => '1'])->assertRedirect();
        $this->as('ik')->post($this->url('/ik/izin/turler'), ['name' => 'Çalışma öncesi izin', 'accrual' => 'unlimited'])->assertSessionHasErrors('name');   // aynı ad
        $this->as('ik')->post($this->url('/ik/izin/turler'), ['name' => 'Hak türü eksik', 'accrual' => 'fixed'])->assertSessionHasErrors('annual_days');
        $this->as('ik')->post($this->url('/ik/izin/turler'), ['name' => 'Kıdemli', 'accrual' => 'seniority'])->assertSessionHasErrors('tier_years');
        $this->as('ik')->post($this->url('/ik/izin/turler'), ['name' => 'Kıdemli', 'accrual' => 'seniority', 'tier_years' => [0 => '3', 1 => '1'], 'tier_days' => [0 => '20', 1 => '10']])->assertRedirect();

        $this->inA();
        $kidemli = HrmLeaveType::where('name', 'Kıdemli')->firstOrFail();
        $this->assertEquals([['years' => 1, 'days' => 10], ['years' => 3, 'days' => 20]], $kidemli->seniority_tiers);
        $this->assertFalse((bool) $kidemli->is_paid);   // işaretlenmedi → ücretsiz

        $type = HrmLeaveType::where('name', 'Çalışma öncesi izin')->firstOrFail();
        $this->as('ik')->put($this->url('/ik/izin/turler/'.$type->id), ['name' => 'Ön izin', 'accrual' => 'fixed', 'annual_days' => '4', 'is_paid' => '1'])->assertRedirect();
        $this->inA();
        $this->assertSame(4.0, $type->fresh()->annual_days);

        $this->as('ik')->put($this->url('/ik/izin/turler/'.$type->id.'/durum'))->assertRedirect();
        $this->as('ik')->get($this->url('/ik/izin/yeni'))->assertOk()->assertDontSee('Ön izin');   // pasif tür seçilemez

        $this->as('ik')->delete($this->url('/ik/izin/turler/'.$type->id))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmLeaveType::find($type->id));
    }

    public function test_kullanimdaki_izin_turu_silinemez(): void
    {
        $this->inA();
        $e = $this->emp(['hire_date' => '2015-01-01']);
        $t = $this->typeId('Mazeret izni');
        $this->req($e->id, $t, '2027-03-01', '2027-03-01');

        $this->as('sahip')->delete($this->url('/ik/izin/turler/'.$t))->assertSessionHasErrors('name');
        $this->inA();
        $this->assertNotNull(HrmLeaveType::find($t));
    }

    // ── Tatiller ──

    public function test_tatil_ekle_sabit_tatilleri_ekle_sil_ve_gun_hesabina_yansir(): void
    {
        $this->as('ik')->post($this->url('/ik/izin/tatiller'), ['date' => '2027-01-06', 'name' => 'Özel tatil'])->assertRedirect();
        $this->as('ik')->post($this->url('/ik/izin/tatiller'), ['date' => '2027-01-06', 'name' => 'Tekrar'])->assertSessionHasErrors('date');

        $this->as('ik')->post($this->url('/ik/izin/tatiller/sabit'), ['year' => 2027])->assertRedirect();
        $this->inA();
        $this->assertSame(8, HrmHoliday::count());   // 1 elle + 7 sabit
        $this->as('ik')->post($this->url('/ik/izin/tatiller/sabit'), ['year' => 2027])->assertRedirect();
        $this->inA();
        $this->assertSame(8, HrmHoliday::count());   // tekrar eklenmez

        $e = $this->emp(['hire_date' => '2015-01-01']);
        $this->as('ik')->post($this->url('/ik/izin'), ['employee_id' => $e->id, 'leave_type_id' => $this->typeId('Mazeret izni'), 'start_date' => '2027-01-04', 'end_date' => '2027-01-08'])->assertRedirect();
        $this->inA();
        $this->assertSame(4.0, HrmLeaveRequest::firstOrFail()->days);   // 6 Ocak tatil, sayılmadı

        $holiday = HrmHoliday::whereDate('date', '2027-01-06')->firstOrFail();
        $this->as('ik')->get($this->url('/ik/izin/tatiller?yil=2027'))->assertOk()->assertSee('Özel tatil');
        $this->as('ik')->delete($this->url('/ik/izin/tatiller/'.$holiday->id))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmHoliday::find($holiday->id));
    }

    // ── Devamsızlık ──

    public function test_devamsizlik_kaydi_ekle_listele_sil(): void
    {
        $this->inA();
        $e = $this->emp(['first_name' => 'Geç', 'last_name' => 'Kalan']);

        $this->as('ik')->post($this->url('/ik/izin/devamsizlik'), ['employee_id' => $e->id, 'date' => '2027-03-10', 'kind' => 'gec', 'note' => 'Trafik'])->assertRedirect();
        $this->as('ik')->post($this->url('/ik/izin/devamsizlik'), ['employee_id' => $e->id, 'date' => '2027-03-11', 'kind' => 'yanlis'])->assertSessionHasErrors('kind');

        $this->as('ik')->get($this->url('/ik/izin/devamsizlik?ay=2027-03'))->assertOk()->assertSee('Geç Kalan')->assertSee('Geç geldi');
        $this->as('ik')->get($this->url('/ik/izin/devamsizlik?ay=2027-04'))->assertOk()->assertSee('Bu ay için kayıt yok.');   // personel adı yalnızca ekleme listesinde geçer

        $this->inA();
        $absence = HrmAbsence::firstOrFail();
        $this->as('ik')->delete($this->url('/ik/izin/devamsizlik/'.$absence->id))->assertRedirect();
        $this->inA();
        $this->assertSame(0, HrmAbsence::count());

        $this->setFeature($this->a, 'izin.devamsizlik', false);
        $this->as('ik')->get($this->url('/ik/izin/devamsizlik'))->assertNotFound();
    }

    // ── A/B izolasyonu (Modules/README kural 10) ──

    public function test_a_firmasi_b_firmasinin_izin_verilerini_goremez_degistiremez(): void
    {
        $this->inB();
        $bDept = HrmDepartment::create(['name' => 'B Departmanı']);
        $bEmp = $this->emp(['first_name' => 'Gizli', 'last_name' => 'BPersonel', 'department_id' => $bDept->id, 'hire_date' => '2015-01-01']);
        $bType = $this->typeId('Mazeret izni');
        $bLeave = $this->req($bEmp->id, $bType, '2027-03-01', '2027-03-01');
        $bApproved = $this->req($bEmp->id, $bType, '2027-03-08', '2027-03-08', 'approved');
        $bHoliday = HrmHoliday::create(['date' => '2027-03-15', 'name' => 'B tatili']);
        $bAbsence = HrmAbsence::create(['employee_id' => $bEmp->id, 'date' => '2027-03-16', 'kind' => 'gec']);
        $bOnlyType = HrmLeaveType::create(['name' => 'Yalnızca B türü', 'accrual' => 'unlimited', 'is_paid' => true, 'is_active' => true]);

        // Görünürlük
        $this->as('sahip')->get($this->url('/ik/izin'))->assertOk()->assertDontSee('BPersonel');
        $this->as('sahip')->get($this->url('/ik/izin?q=BPersonel'))->assertSee('Kayıt bulunamadı')->assertDontSee('Gizli BPersonel');
        $this->as('sahip')->get($this->url('/ik/izin/takvim?ay=2027-03'))->assertOk()->assertDontSee('BPersonel');
        $this->as('sahip')->get($this->url('/ik/izin/bakiyeler'))->assertOk()->assertDontSee('BPersonel');
        $this->as('sahip')->get($this->url('/ik/izin/tatiller?yil=2027'))->assertOk()->assertDontSee('B tatili');
        $this->as('sahip')->get($this->url('/ik/izin/devamsizlik?ay=2027-03'))->assertOk()->assertDontSee('BPersonel');
        $this->as('sahip')->get($this->url('/ik/izin/turler'))->assertOk()->assertDontSee('Yalnızca B türü');

        // Başka firmanın talebine işlem: bulunamaz
        $this->as('sahip')->post($this->url('/ik/izin/talepler/'.$bLeave->id.'/onayla'))->assertNotFound();
        $this->as('sahip')->post($this->url('/ik/izin/talepler/'.$bLeave->id.'/reddet'), ['decision_note' => 'x'])->assertNotFound();
        $this->as('sahip')->post($this->url('/ik/izin/talepler/'.$bApproved->id.'/iptal'))->assertNotFound();
        $this->as('sahip')->get($this->url('/ik/izin/bakiyeler/'.$bEmp->id))->assertNotFound();
        $this->as('sahip')->put($this->url('/ik/izin/bakiyeler/'.$bEmp->id), ['entitled' => []])->assertNotFound();
        $this->as('sahip')->get($this->url('/ik/izin/turler/'.$bOnlyType->id.'/duzenle'))->assertNotFound();
        $this->as('sahip')->put($this->url('/ik/izin/turler/'.$bOnlyType->id), ['name' => 'Ele geçti', 'accrual' => 'unlimited'])->assertNotFound();
        $this->as('sahip')->put($this->url('/ik/izin/turler/'.$bOnlyType->id.'/durum'))->assertNotFound();
        $this->as('sahip')->delete($this->url('/ik/izin/turler/'.$bOnlyType->id))->assertNotFound();
        $this->as('sahip')->delete($this->url('/ik/izin/tatiller/'.$bHoliday->id))->assertNotFound();
        $this->as('sahip')->delete($this->url('/ik/izin/devamsizlik/'.$bAbsence->id))->assertNotFound();

        // A'da kayıt oluştururken B'nin personeli, türü, ID'leri kullanılamaz
        $this->inA();
        $aEmp = $this->emp(['hire_date' => '2015-01-01']);
        $aType = $this->typeId('Mazeret izni');
        $this->as('sahip')->post($this->url('/ik/izin'), ['employee_id' => $bEmp->id, 'leave_type_id' => $aType, 'start_date' => '2027-04-05', 'end_date' => '2027-04-05'])->assertSessionHasErrors('employee_id');
        $this->as('sahip')->post($this->url('/ik/izin'), ['employee_id' => $aEmp->id, 'leave_type_id' => $bOnlyType->id, 'start_date' => '2027-04-05', 'end_date' => '2027-04-05'])->assertSessionHasErrors('leave_type_id');
        $this->as('sahip')->post($this->url('/ik/izin/devamsizlik'), ['employee_id' => $bEmp->id, 'date' => '2027-04-05', 'kind' => 'gec'])->assertSessionHasErrors('employee_id');

        // B'nin verisi değişmedi
        $this->inB();
        $this->assertSame('pending', $bLeave->fresh()->status);
        $this->assertSame('approved', $bApproved->fresh()->status);
        $this->assertNotNull(HrmHoliday::find($bHoliday->id));
        $this->assertNotNull(HrmAbsence::find($bAbsence->id));
        $this->assertSame('Yalnızca B türü', $bOnlyType->fresh()->name);
        $this->assertTrue($bOnlyType->fresh()->is_active);

        $this->inA();
        $this->assertSame(0, HrmLeaveRequest::count());
        $this->assertSame(0, HrmAbsence::count());
    }

    public function test_ayni_tur_adi_ve_tatil_tarihi_iki_firmada_serbest_bakiye_ayri(): void
    {
        // Her iki firmada da "Yıllık izin" var (setUp); aynı tatil tarihi iki firmada da eklenebilir
        $this->as('sahip')->post($this->url('/ik/izin/tatiller'), ['date' => '2027-05-05', 'name' => 'Ortak tarih'])->assertRedirect();
        $this->as('bsahip')->post($this->url('/ik/izin/tatiller', 'firmab'), ['date' => '2027-05-05', 'name' => 'Ortak tarih'])->assertRedirect();
        $this->assertSame(2, HrmHoliday::withoutGlobalScopes()->whereDate('date', '2027-05-05')->count());
        $this->assertSame(2, HrmLeaveType::withoutGlobalScopes()->where('name', 'Yıllık izin')->count());

        // B'nin onaylı izni A personelinin bakiyesini etkilemez
        $this->inB();
        $bEmp = $this->emp(['hire_date' => '2015-01-01']);
        $bYillik = $this->typeId('Yıllık izin');
        $this->req($bEmp->id, $bYillik, '2027-03-01', '2027-03-05', 'approved', 5);

        $this->inA();
        $aEmp = $this->emp(['hire_date' => '2015-01-01']);
        $aYillik = $this->typeId('Yıllık izin');
        $s = LeaveCalculator::summary(collect([$aEmp]), collect([HrmLeaveType::find($aYillik)]), 2027)[$aEmp->id][$aYillik];
        $this->assertSame(20.0, $s['entitled']);   // 12 yıllık hizmet → 5+ yıl basamağı
        $this->assertSame(0.0, $s['used']);
    }
}
