<?php

namespace Tests\Feature\Hrm;

use App\Core\Audit\Models\AuditLog;
use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Hrm\Models\HrmBenefitType;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmEmployeeBenefit;
use Modules\Hrm\Models\HrmPosition;
use Modules\Hrm\Models\HrmRole;
use Modules\Hrm\Models\HrmRoleAssignment;
use Modules\Hrm\Models\HrmSalary;
use Modules\Hrm\Models\HrmSalaryBand;
use Modules\Hrm\Models\HrmSetting;
use Tests\TestCase;

/** Modül 10 - Ücret ve Yan Haklar: yetki, şifreli saklama, geçmiş, onay akışı, yan haklar, planlama ve A/B izolasyonu. */
class SalaryTest extends TestCase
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
            app(CurrentOrganization::class)->clear();
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'hrm', 'starts_at' => now()->subDay()->toDateString()]);
            app(CurrentOrganization::class)->set($org);
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'ucret' => true], 'features' => ['ucret.degisiklik_onayi' => false]]);   // onay testleri özelliği kendisi açar
        }

        app(CurrentOrganization::class)->clear();

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'ik' => [$this->a, 'member', 'manager'],
            'gorevli' => [$this->a, 'member', 'staff'],    // özel rol: ücret modülü var ama "ücret bilgileri" alan yetkisi yok
            'onayci' => [$this->a, 'member', 'staff'],     // özel rol: ücret görür, ekler, onaylar
            'personel' => [$this->a, 'member', 'staff'],
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => $productRole]);
        }

        $this->as('sahip')->get($this->url('/ik/ucret'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/ucret', 'firmab'))->assertOk();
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

        return HrmEmployee::create($attrs + ['employee_number' => 'U'.$n, 'first_name' => 'Ad'.$n, 'last_name' => 'Soyad'.$n]);
    }

    private function giveRole(string $user, string $scope, array $permissions): void
    {
        $this->inA();
        $role = HrmRole::create(['name' => 'Özel '.$user, 'scope' => $scope, 'permissions' => $permissions]);
        HrmRoleAssignment::create(['membership_id' => $this->m[$user]->id, 'hrm_role_id' => $role->id]);
    }

    private function setFeature(Organization $org, string $key, bool $on): void
    {
        app(CurrentOrganization::class)->set($org);
        $row = HrmSetting::first();
        $row->update(['features' => array_merge($row->features ?? [], [$key => $on])]);
    }

    private function addSalary(string $user, int $employeeId, array $extra = [])
    {
        return $this->as($user)->post($this->url("/ik/ucret/personel/{$employeeId}"), $extra + [
            'effective_date' => now()->subDay()->toDateString(), 'gross' => '45000', 'net' => '35000', 'period' => 'aylik', 'currency' => 'TRY', 'reason' => 'İşe giriş',
        ]);
    }

    // ── Yetki ──

    public function test_ucret_alan_yetkisi_olmayan_kullanici_erisemez(): void
    {
        $this->inA();
        $e = $this->emp();
        $this->giveRole('gorevli', 'all', ['ucret.view', 'ucret.create', 'personel.view']);   // alan.ucret YOK

        $this->as('gorevli')->get($this->url('/ik/ucret'))->assertForbidden();
        $this->as('gorevli')->get($this->url("/ik/ucret/personel/{$e->id}"))->assertForbidden();
        $this->addSalary('gorevli', $e->id)->assertForbidden();
        $this->as('gorevli')->get($this->url('/ik/ucret/disa-aktar'))->assertForbidden();

        $this->inA();
        $this->assertSame(0, HrmSalary::count());
    }

    public function test_personel_rolu_ucret_goremez(): void
    {
        $this->as('personel')->get($this->url('/ik/ucret'))->assertForbidden();
    }

    // ── Kayıt, şifreli saklama, geçmiş ──

    public function test_ucret_ekle_sifreli_saklanir_ve_islem_kaydi_tutulur(): void
    {
        $this->inA();
        $e = $this->emp(['first_name' => 'Maaşlı', 'last_name' => 'Kişi']);

        $this->addSalary('ik', $e->id)->assertRedirect();

        $this->inA();
        $s = HrmSalary::firstOrFail();
        $this->assertSame(45000.0, $s->grossValue());
        $this->assertSame(35000.0, $s->netValue());
        $this->assertSame('approved', $s->status);

        // veritabanında düz metin değil
        $raw = DB::table('hrm_salaries')->where('id', $s->id)->value('gross');
        $this->assertStringNotContainsString('45000', (string) $raw);

        $log = AuditLog::where('action', 'hrm.salary_changed')->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('45000', $log->description);

        $this->as('ik')->get($this->url("/ik/ucret/personel/{$e->id}"))->assertOk()->assertSee('İşe giriş');
        $this->as('ik')->get($this->url('/ik/ucret'))->assertOk()->assertSee('Maaşlı Kişi');
    }

    public function test_guncel_ucret_yururlukteki_en_son_kayittir(): void
    {
        $this->inA();
        $e = $this->emp();

        $this->addSalary('ik', $e->id, ['effective_date' => now()->subYear()->toDateString(), 'gross' => '30000', 'net' => '', 'reason' => 'Eski'])->assertRedirect();
        $this->addSalary('ik', $e->id, ['effective_date' => now()->subMonth()->toDateString(), 'gross' => '40000', 'net' => '', 'reason' => 'Zam'])->assertRedirect();
        $this->addSalary('ik', $e->id, ['effective_date' => now()->addMonth()->toDateString(), 'gross' => '50000', 'net' => '', 'reason' => 'Gelecek'])->assertRedirect();

        $this->as('ik')->get($this->url('/ik/ucret'))->assertSee('40.000,00')->assertDontSee('50.000,00');
        $this->as('ik')->get($this->url("/ik/ucret/personel/{$e->id}"))->assertSee('Eski')->assertSee('Zam')->assertSee('Gelecek');
    }

    public function test_dogrulama_net_brutten_buyuk_olamaz(): void
    {
        $this->inA();
        $e = $this->emp();

        $this->addSalary('ik', $e->id, ['gross' => '1000', 'net' => '2000'])->assertSessionHasErrors('net');
        $this->addSalary('ik', $e->id, ['gross' => '0'])->assertSessionHasErrors('gross');
        $this->addSalary('ik', $e->id, ['gross' => 'abc'])->assertSessionHasErrors('gross');
        $this->inA();
        $this->assertSame(0, HrmSalary::count());
    }

    // ── Onay akışı ──

    public function test_degisiklik_onayi_kapaliysa_kayit_dogrudan_onaylanir_aciksa_beklemeye_girer(): void
    {
        $this->inA();
        $e = $this->emp();
        $this->setFeature($this->a, 'ucret.degisiklik_onayi', true);

        $this->addSalary('ik', $e->id)->assertRedirect();
        $this->inA();
        $this->assertSame('pending', HrmSalary::firstOrFail()->status);

        // onaylanmadan güncel ücret sayılmaz
        $this->as('ik')->get($this->url('/ik/ucret'))->assertDontSee('45.000,00');
    }

    public function test_baska_yetkili_onaylar_talep_eden_kendi_kaydini_onaylayamaz(): void
    {
        $this->inA();
        $e = $this->emp();
        $this->setFeature($this->a, 'ucret.degisiklik_onayi', true);
        $this->giveRole('onayci', 'all', ['ucret.view', 'ucret.create', 'ucret.approve', 'alan.ucret', 'personel.view']);

        $this->addSalary('ik', $e->id)->assertRedirect();
        $this->addSalary('onayci', $e->id, ['gross' => '60000', 'net' => ''])->assertRedirect();

        $this->inA();
        $first = HrmSalary::where('requested_by_user_id', $this->u['ik']->id)->firstOrFail();
        $second = HrmSalary::where('requested_by_user_id', $this->u['onayci']->id)->firstOrFail();

        // onayci kendi talebini onaylayamaz
        $this->as('onayci')->post($this->url("/ik/ucret/kayitlar/{$second->id}/onayla"))->assertSessionHasErrors('salary');
        // ik de kendi açtığı talebi onaylayamaz (işletme yöneticisi değil)
        $this->as('ik')->post($this->url("/ik/ucret/kayitlar/{$first->id}/onayla"))->assertSessionHasErrors('salary');
        // başkasının talebini onaylar
        $this->as('onayci')->post($this->url("/ik/ucret/kayitlar/{$first->id}/onayla"))->assertRedirect();

        $this->inA();
        $this->assertSame('approved', $first->fresh()->status);
        $this->assertSame($this->u['onayci']->id, $first->fresh()->decided_by_user_id);
        $this->assertSame('pending', $second->fresh()->status);
        // karar sonrası tekrar karar verilemez
        $this->as('onayci')->post($this->url("/ik/ucret/kayitlar/{$first->id}/reddet"), ['decision_note' => 'x'])->assertSessionHasErrors('salary');
    }

    public function test_red_gerekcesi_zorunlu(): void
    {
        $this->inA();
        $e = $this->emp();
        $this->setFeature($this->a, 'ucret.degisiklik_onayi', true);
        $this->giveRole('onayci', 'all', ['ucret.view', 'ucret.approve', 'alan.ucret']);

        $this->addSalary('ik', $e->id)->assertRedirect();
        $this->inA();
        $s = HrmSalary::firstOrFail();

        $this->as('onayci')->post($this->url("/ik/ucret/kayitlar/{$s->id}/reddet"))->assertSessionHasErrors('decision_note');
        $this->as('onayci')->post($this->url("/ik/ucret/kayitlar/{$s->id}/reddet"), ['decision_note' => 'Bütçe yok'])->assertRedirect();
        $this->inA();
        $this->assertSame('rejected', $s->fresh()->status);
    }

    public function test_onay_ozelligi_kapaliyken_onay_sayfasi_404(): void
    {
        $this->as('sahip')->get($this->url('/ik/ucret/onaylar'))->assertNotFound();
    }

    // ── Yan haklar ──

    public function test_hazir_yan_hak_turleri_ve_yan_hak_ekle_sonlandir(): void
    {
        $this->inA();
        $this->assertSame(6, HrmBenefitType::count());
        $e = $this->emp();
        $type = HrmBenefitType::where('name', 'Yemek yardımı')->firstOrFail();

        $this->as('ik')->post($this->url("/ik/ucret/personel/{$e->id}/yan-haklar"), [
            'benefit_type_id' => $type->id, 'amount' => '2500', 'period' => 'aylik', 'starts_on' => now()->subMonth()->toDateString(),
        ])->assertRedirect();

        $this->inA();
        $b = HrmEmployeeBenefit::firstOrFail();
        $this->assertSame('2500.00', $b->amount);
        $this->assertStringNotContainsString('2500', (string) DB::table('hrm_employee_benefits')->where('id', $b->id)->value('amount'));
        $this->assertTrue($b->isActive());

        $this->as('ik')->put($this->url("/ik/ucret/yan-haklar/{$b->id}/bitir"), ['ends_on' => now()->toDateString()])->assertRedirect();
        $this->inA();
        $this->assertSame(now()->toDateString(), $b->fresh()->ends_on->toDateString());
        $this->as('ik')->put($this->url("/ik/ucret/yan-haklar/{$b->id}/bitir"), ['ends_on' => now()->subYear()->toDateString()])->assertSessionHasErrors('ends_on');
    }

    public function test_yan_hak_ozelligi_kapaliyken_404(): void
    {
        $this->inA();
        $e = $this->emp();
        $this->setFeature($this->a, 'ucret.yan_haklar', false);
        $type = HrmBenefitType::firstOrFail();

        $this->as('ik')->post($this->url("/ik/ucret/personel/{$e->id}/yan-haklar"), ['benefit_type_id' => $type->id, 'period' => 'aylik', 'starts_on' => now()->toDateString()])->assertNotFound();
        $this->as('ik')->get($this->url('/ik/ucret/yan-hak-turleri'))->assertNotFound();
    }

    public function test_kullanimdaki_yan_hak_turu_silinemez(): void
    {
        $this->inA();
        $e = $this->emp();
        $type = HrmBenefitType::where('name', 'Prim')->firstOrFail();
        HrmEmployeeBenefit::create(['employee_id' => $e->id, 'benefit_type_id' => $type->id, 'period' => 'aylik', 'starts_on' => now()->toDateString()]);

        $this->as('sahip')->delete($this->url("/ik/ucret/yan-hak-turleri/{$type->id}"))->assertSessionHasErrors('name');
        $this->inA();
        $this->assertTrue(HrmBenefitType::whereKey($type->id)->exists());
    }

    // ── Planlama ──

    public function test_pozisyon_araligi_ve_aralik_disi_sayisi(): void
    {
        $this->inA();
        $p = HrmPosition::create(['name' => 'Yazılımcı']);
        $e = $this->emp(['position_id' => $p->id, 'status' => 'active']);
        $this->addSalary('sahip', $e->id, ['gross' => '90000', 'net' => ''])->assertRedirect();

        $this->as('sahip')->put($this->url("/ik/ucret/planlama/pozisyon/{$p->id}"), ['min_gross' => '30000', 'max_gross' => '60000'])->assertRedirect();
        $this->as('sahip')->put($this->url("/ik/ucret/planlama/pozisyon/{$p->id}"), ['min_gross' => '70000', 'max_gross' => '60000'])->assertSessionHasErrors('min_gross');
        $this->as('sahip')->put($this->url("/ik/ucret/planlama/pozisyon/{$p->id}"), ['min_gross' => '30000'])->assertSessionHasErrors('min_gross');

        $this->inA();
        $this->assertSame('30000.00', HrmSalaryBand::firstOrFail()->min_gross);
        $this->as('sahip')->get($this->url('/ik/ucret/planlama'))->assertOk()->assertSee('1 kişi');
    }

    public function test_departman_butcesi_kaydedilir_ve_planlama_yalniz_tum_kapsamli_rollere_acik(): void
    {
        $this->inA();
        $d = HrmDepartment::create(['name' => 'Ar-Ge']);

        $this->as('sahip')->put($this->url("/ik/ucret/planlama/departman/{$d->id}"), ['year' => 2027, 'monthly_gross' => '500000'])->assertRedirect();
        $this->inA();
        $this->assertSame('500000.00', \Modules\Hrm\Models\HrmDepartmentBudget::firstOrFail()->monthly_gross);

        $this->giveRole('onayci', 'department', ['ucret.view', 'ucret.update', 'alan.ucret']);
        $this->as('onayci')->get($this->url('/ik/ucret/planlama'))->assertForbidden();
        $this->as('onayci')->put($this->url("/ik/ucret/planlama/departman/{$d->id}"), ['year' => 2027, 'monthly_gross' => '1'])->assertForbidden();
    }

    // ── Dışa aktarma ──

    public function test_disa_aktarma_yetkili_icin_csv_ve_kayit_birakir(): void
    {
        $this->inA();
        $e = $this->emp(['status' => 'active', 'first_name' => '=HYPERLINK', 'last_name' => 'Test']);
        $this->addSalary('sahip', $e->id)->assertRedirect();

        $response = $this->as('sahip')->get($this->url('/ik/ucret/disa-aktar'));
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('45000,00', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);   // formül enjeksiyonu engellenir
        $this->assertTrue(AuditLog::where('action', 'hrm.salary_exported')->exists());
    }

    // ── A/B izolasyonu ──

    public function test_firma_b_ucretleri_firma_a_dan_gorunmez_ve_yazilamaz(): void
    {
        $this->inB();
        $be = $this->emp(['first_name' => 'Gizli', 'last_name' => 'BPersonel', 'status' => 'active']);
        HrmSalary::create(['employee_id' => $be->id, 'effective_date' => now()->subDay()->toDateString(), 'gross' => '99999', 'currency' => 'TRY', 'period' => 'aylik', 'status' => 'approved']);

        $this->inA();
        $this->emp(['status' => 'active']);

        $this->as('sahip')->get($this->url('/ik/ucret'))->assertDontSee('BPersonel')->assertDontSee('99.999');
        $this->as('sahip')->get($this->url("/ik/ucret/personel/{$be->id}"))->assertNotFound();
        $this->addSalary('sahip', $be->id)->assertNotFound();

        $csv = $this->as('sahip')->get($this->url('/ik/ucret/disa-aktar'))->streamedContent();
        $this->assertStringNotContainsString('BPersonel', $csv);
        $this->assertStringNotContainsString('99999', $csv);

        $this->inB();
        $this->assertSame(1, HrmSalary::count());
        $this->inA();
        $this->assertSame(0, HrmSalary::count());
    }

    public function test_firma_b_pozisyon_ve_departmanina_a_dan_yazilamaz(): void
    {
        $this->inB();
        $bp = HrmPosition::create(['name' => 'B Pozisyonu']);
        $bd = HrmDepartment::create(['name' => 'B Departmanı']);

        $this->as('sahip')->put($this->url("/ik/ucret/planlama/pozisyon/{$bp->id}"), ['min_gross' => '1', 'max_gross' => '2'])->assertNotFound();
        $this->as('sahip')->put($this->url("/ik/ucret/planlama/departman/{$bd->id}"), ['year' => 2027, 'monthly_gross' => '1'])->assertNotFound();

        $this->inB();
        $this->assertSame(0, HrmSalaryBand::count());
    }
}
