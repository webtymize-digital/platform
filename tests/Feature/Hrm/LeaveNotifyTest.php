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
use Illuminate\Support\Facades\Notification;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Models\HrmRole;
use Modules\Hrm\Models\HrmRoleAssignment;
use Modules\Hrm\Models\HrmSetting;
use Modules\Hrm\Notifications\LeaveRequested;
use Tests\TestCase;

/** Yeni izin talebi açılınca onaylayabilecek kişilere bildirim: kapsam, kendi talebi, pasif üyelik, modül anahtarı, A/B izolasyonu. */
class LeaveNotifyTest extends TestCase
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

    private function ask(string $as, HrmEmployee $employee): void
    {
        $this->as($as)->post($this->url('/ik/izin'), [
            'employee_id' => $employee->id, 'leave_type_id' => $this->typeId,
            'start_date' => '2027-03-02', 'end_date' => '2027-03-03', 'reason' => 'Özel sebep',
        ])->assertRedirect();
    }

    public function test_talep_onaylayabilecek_kisilere_bildirim_gider(): void
    {
        Notification::fake();

        $this->ask('personel', $this->pers);

        foreach (['sahip', 'ik', 'mudur'] as $user) {
            Notification::assertSentTo($this->u[$user], LeaveRequested::class);
        }
        // başka departmanın yöneticisi, talebi açan, rolsüz çalışan ve başka firma almaz
        foreach (['mudur2', 'personel', 'diger', 'bsahip'] as $user) {
            Notification::assertNotSentTo($this->u[$user], LeaveRequested::class);
        }
    }

    public function test_bildirim_metni_isim_ve_tarih_icerir_izin_turunu_icermez(): void
    {
        Notification::fake();

        $this->ask('personel', $this->pers);

        Notification::assertSentTo($this->u['ik'], LeaveRequested::class, function (LeaveRequested $n) {
            $body = $n->body();

            return str_contains($body, 'Pınar Personel') && str_contains($body, '02.03.2027 - 03.03.2027')
                && ! str_contains($body, 'Ücretsiz') && ! str_contains($body, 'Özel sebep')
                && $n->path() === '/ik/izin';
        });
    }

    public function test_departman_yoneticisi_kendi_talebinde_onaylayici_sayilmaz(): void
    {
        Notification::fake();

        $this->ask('mudur', $this->mudurKaydi);

        Notification::assertNotSentTo($this->u['mudur'], LeaveRequested::class);
        Notification::assertSentTo($this->u['sahip'], LeaveRequested::class);
        Notification::assertSentTo($this->u['ik'], LeaveRequested::class);
        Notification::assertNotSentTo($this->u['mudur2'], LeaveRequested::class);
    }

    public function test_ik_baskasi_adina_talep_acinca_calisan_ve_yonetici_haberdar_olur(): void
    {
        Notification::fake();

        $this->ask('ik', $this->pers);

        Notification::assertNotSentTo($this->u['ik'], LeaveRequested::class);   // talebi açan
        Notification::assertSentTo($this->u['sahip'], LeaveRequested::class);
        Notification::assertSentTo($this->u['mudur'], LeaveRequested::class);
    }

    public function test_pasif_uyelik_bildirim_almaz(): void
    {
        Notification::fake();
        $this->m['ik']->update(['status' => 'disabled']);

        $this->ask('personel', $this->pers);

        Notification::assertNotSentTo($this->u['ik'], LeaveRequested::class);
        Notification::assertSentTo($this->u['sahip'], LeaveRequested::class);
    }

    public function test_bildirim_modulu_kapaliyken_gonderilmez_talep_yine_olusur(): void
    {
        Notification::fake();
        $this->inA();
        HrmSetting::firstOrFail()->update(['modules' => ['personel' => true, 'organizasyon' => true, 'izin' => true, 'bildirim' => false]]);

        $this->ask('personel', $this->pers);

        Notification::assertNothingSent();
        $this->inA();
        $this->assertSame(1, HrmLeaveRequest::count());
    }

    public function test_gecersiz_talepte_bildirim_gitmez(): void
    {
        Notification::fake();

        $this->as('personel')->post($this->url('/ik/izin'), ['employee_id' => $this->pers->id, 'leave_type_id' => $this->typeId, 'start_date' => '2027-03-06', 'end_date' => '2027-03-07'])->assertSessionHasErrors('start_date');

        Notification::assertNothingSent();
    }

    public function test_firma_b_sahibi_a_talebinden_haberdar_olmaz_ve_tersi(): void
    {
        Notification::fake();

        $this->ask('personel', $this->pers);

        Notification::assertNotSentTo($this->u['bsahip'], LeaveRequested::class);
        Notification::assertSentToTimes($this->u['sahip'], LeaveRequested::class, 1);
    }
}
