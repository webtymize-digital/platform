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
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmOvertimeRequest;
use Modules\Hrm\Models\HrmScheduleAssignment;
use Modules\Hrm\Models\HrmSetting;
use Modules\Hrm\Models\HrmTimeEntry;
use Modules\Hrm\Models\HrmWorkSchedule;
use Modules\Hrm\Support\Timesheet;
use Tests\TestCase;

/** Modül 4 - Devam takibi: giriş/çıkış, elle kayıt ve onay, düzeltme geçmişi, fazla mesai, puantaj, çalışma düzenleri, kapsam, özellik anahtarları ve A/B izolasyonu. */
class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];
    private HrmEmployee $pers;   // 'personel' kullanıcısının kaydı (A)
    private HrmEmployee $other;  // A'da başka personel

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
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'devam' => true], 'features' => []]);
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

        // Rolleri ve varsayılan düzeni oluşturmak için her firmada bir kez açılış.
        $this->as('sahip')->get($this->url('/ik/devam'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/devam', 'firmab'))->assertOk();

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

    private function entry(HrmEmployee $e, string $in, ?string $out, string $status = 'approved'): HrmTimeEntry
    {
        $this->inA();

        return HrmTimeEntry::create([
            'employee_id' => $e->id, 'work_date' => Carbon::parse($in)->toDateString(), 'clock_in' => $in, 'clock_out' => $out,
            'source' => 'manual', 'status' => $status,
        ]);
    }

    public function test_varsayilan_duzen_bir_kez_olusur(): void
    {
        $this->inA();
        $this->assertSame(1, HrmWorkSchedule::count());
        $this->as('sahip')->get($this->url('/ik/devam'))->assertOk();
        $this->inA();
        $this->assertSame(1, HrmWorkSchedule::count());
        $this->assertTrue((bool) HrmWorkSchedule::first()->is_default);
    }

    public function test_personel_giris_cikis_yapar_ve_kaydi_onaylidir(): void
    {
        $this->as('personel')->post($this->url('/ik/devam/giris'))->assertRedirect();
        $this->inA();
        $e = HrmTimeEntry::where('employee_id', $this->pers->id)->firstOrFail();
        $this->assertSame('approved', $e->status);
        $this->assertNull($e->clock_out);
        $this->assertSame('web', $e->source);

        // ikinci giriş engellenir
        $this->as('personel')->post($this->url('/ik/devam/giris'))->assertSessionHasErrors('clock');
        $this->inA();
        $this->assertSame(1, HrmTimeEntry::where('employee_id', $this->pers->id)->count());

        $this->as('personel')->post($this->url('/ik/devam/cikis'))->assertRedirect();
        $this->inA();
        $this->assertNotNull($e->fresh()->clock_out);
        $this->assertGreaterThanOrEqual(2, $e->logs()->count());
    }

    public function test_hesabi_personele_bagli_olmayan_giris_yapamaz(): void
    {
        $this->as('ik')->post($this->url('/ik/devam/giris'))->assertSessionHasErrors('clock');
        $this->inA();
        $this->assertSame(0, HrmTimeEntry::count());
    }

    public function test_cikis_acik_giris_yoksa_hata_verir(): void
    {
        $this->as('personel')->post($this->url('/ik/devam/cikis'))->assertSessionHasErrors('clock');
    }

    public function test_personelin_kendi_elle_kaydi_onaya_duser_ve_ik_onaylar(): void
    {
        $this->as('personel')->post($this->url('/ik/devam/kayitlar'), [
            'employee_id' => $this->pers->id, 'clock_in' => '2026-11-02 09:00', 'clock_out' => '2026-11-02 18:00', 'note' => 'Kart okutmayı unuttum',
        ])->assertRedirect();

        $this->inA();
        $e = HrmTimeEntry::where('employee_id', $this->pers->id)->firstOrFail();
        $this->assertSame('pending', $e->status);

        // personel kendi kaydını onaylayamaz (yetkisi yok)
        $this->as('personel')->post($this->url("/ik/devam/kayitlar/{$e->id}/onayla"))->assertForbidden();

        $this->as('ik')->post($this->url("/ik/devam/kayitlar/{$e->id}/onayla"))->assertRedirect();
        $this->inA();
        $this->assertSame('approved', $e->fresh()->status);
        $this->assertNotNull($e->fresh()->decided_at);
    }

    public function test_ik_baskasi_icin_girdigi_kayit_dogrudan_onaylidir_ve_gerekce_zorunludur(): void
    {
        $this->as('ik')->post($this->url('/ik/devam/kayitlar'), [
            'employee_id' => $this->other->id, 'clock_in' => '2026-11-02 09:00', 'clock_out' => '2026-11-02 17:00', 'note' => '',
        ])->assertSessionHasErrors('note');

        $this->as('ik')->post($this->url('/ik/devam/kayitlar'), [
            'employee_id' => $this->other->id, 'clock_in' => '2026-11-02 09:00', 'clock_out' => '2026-11-02 17:00', 'note' => 'Sahada çalıştı',
        ])->assertRedirect();

        $this->inA();
        $this->assertSame('approved', HrmTimeEntry::where('employee_id', $this->other->id)->firstOrFail()->status);
    }

    public function test_reddetmek_gerekce_ister_ve_reddedilen_puantaja_girmez(): void
    {
        $e = $this->entry($this->other, '2026-11-03 09:00', '2026-11-03 18:00', 'pending');

        $this->as('ik')->post($this->url("/ik/devam/kayitlar/{$e->id}/reddet"), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->as('ik')->post($this->url("/ik/devam/kayitlar/{$e->id}/reddet"), ['reason' => 'Hatalı giriş'])->assertRedirect();

        $this->inA();
        $this->assertSame('rejected', $e->fresh()->status);
        $sheet = Timesheet::build(collect([$this->other]), Carbon::create(2026, 11, 1), false);
        $this->assertSame(0, $sheet[$this->other->id]['totals']['worked']);

        // reddedilen kayıt düzenlenemez
        $this->as('ik')->put($this->url("/ik/devam/kayitlar/{$e->id}"), ['clock_in' => '2026-11-03 09:00', 'clock_out' => '2026-11-03 18:00', 'reason' => 'x'])->assertSessionHasErrors('entry');
    }

    public function test_duzeltme_gerekce_ister_ve_gecmise_eski_yeni_saati_yazar(): void
    {
        $e = $this->entry($this->other, '2026-11-02 09:00', '2026-11-02 17:00');

        $this->as('ik')->put($this->url("/ik/devam/kayitlar/{$e->id}"), ['clock_in' => '2026-11-02 09:00', 'clock_out' => '2026-11-02 18:00', 'reason' => ''])->assertSessionHasErrors('reason');

        $this->as('ik')->put($this->url("/ik/devam/kayitlar/{$e->id}"), ['clock_in' => '2026-11-02 09:00', 'clock_out' => '2026-11-02 18:00', 'reason' => 'Çıkış saati yanlış girilmişti'])->assertRedirect();

        $this->inA();
        $fresh = $e->fresh();
        $this->assertSame('18:00', $fresh->clock_out->format('H:i'));
        $log = $fresh->logs()->where('action', 'edited')->firstOrFail();
        $this->assertStringContainsString('17:00', $log->detail);
        $this->assertStringContainsString('18:00', $log->detail);
        $this->assertSame('Çıkış saati yanlış girilmişti', $log->reason);
    }

    public function test_cakisan_kayit_ve_gecersiz_saatler_reddedilir(): void
    {
        $this->entry($this->other, '2026-11-02 09:00', '2026-11-02 12:00');

        $this->as('ik')->post($this->url('/ik/devam/kayitlar'), [
            'employee_id' => $this->other->id, 'clock_in' => '2026-11-02 11:00', 'clock_out' => '2026-11-02 13:00', 'note' => 'çakışma',
        ])->assertSessionHasErrors('clock_in');

        $this->as('ik')->post($this->url('/ik/devam/kayitlar'), [
            'employee_id' => $this->other->id, 'clock_in' => '2026-11-04 12:00', 'clock_out' => '2026-11-04 10:00', 'note' => 'ters',
        ])->assertSessionHasErrors('clock_out');

        $this->as('ik')->post($this->url('/ik/devam/kayitlar'), [
            'employee_id' => $this->other->id, 'clock_in' => now()->addDay()->format('Y-m-d H:i'), 'note' => 'gelecek',
        ])->assertSessionHasErrors('clock_in');

        $this->inA();
        $this->assertSame(1, HrmTimeEntry::where('employee_id', $this->other->id)->count());
    }

    public function test_personel_yalniz_kendi_kayitlarini_gorur_ve_duzeltemez(): void
    {
        $own = $this->entry($this->pers, '2026-11-02 09:00', '2026-11-02 18:00');
        $theirs = $this->entry($this->other, '2026-11-02 09:00', '2026-11-02 18:00');

        $html = $this->as('personel')->get($this->url('/ik/devam?baslangic=2026-11-01&bitis=2026-11-30'))->assertOk()->getContent();
        $this->assertStringContainsString('Pınar', $html);
        $this->assertStringNotContainsString('Oya', $html);

        $this->as('personel')->get($this->url("/ik/devam/kayitlar/{$own->id}/duzenle"))->assertForbidden();
        $this->as('personel')->put($this->url("/ik/devam/kayitlar/{$theirs->id}"), ['clock_in' => '2026-11-02 08:00', 'clock_out' => '2026-11-02 18:00', 'reason' => 'x'])->assertForbidden();
        $this->inA();
        $this->assertSame('09:00', $theirs->fresh()->clock_in->format('H:i'));
    }

    public function test_personel_baskasinin_adina_elle_kayit_giremez(): void
    {
        $this->as('personel')->post($this->url('/ik/devam/kayitlar'), [
            'employee_id' => $this->other->id, 'clock_in' => '2026-11-02 09:00', 'clock_out' => '2026-11-02 18:00', 'note' => 'deneme',
        ])->assertSessionHasErrors('employee_id');
        $this->inA();
        $this->assertSame(0, HrmTimeEntry::count());
    }

    public function test_puantaj_gec_kalma_eksik_ve_fazla_mesai_hesaplar(): void
    {
        $this->entry($this->other, '2026-11-02 09:20', '2026-11-02 18:00');   // pzt: 20 dk geç, 460 dk çalışılan
        $this->entry($this->other, '2026-11-03 09:00', '2026-11-03 19:30');   // sal: 570 dk çalışılan, 90 dk fazla
        $this->inA();
        HrmOvertimeRequest::create(['employee_id' => $this->other->id, 'work_date' => '2026-11-03', 'minutes' => 60, 'status' => 'approved']);
        HrmOvertimeRequest::create(['employee_id' => $this->other->id, 'work_date' => '2026-11-02', 'minutes' => 120, 'status' => 'pending']);   // onaysız sayılmaz

        $t = Timesheet::build(collect([$this->other]), Carbon::create(2026, 11, 1), false)[$this->other->id]['totals'];

        $this->assertSame(21, $t['workdays']);
        $this->assertSame(21 * 480, $t['expected']);
        $this->assertSame(460 + 570, $t['worked']);
        $this->assertSame(20, $t['late_minutes']);
        $this->assertSame(1, $t['late_days']);
        $this->assertSame(60, $t['overtime']);
        $this->assertSame(20, $t['missing']);
        $this->assertSame(19, $t['absent_days']);
    }

    public function test_puantajda_ayrilmis_personel_listelenmez_kayit_yoksa_devamsizlik_hesaplanmaz(): void
    {
        $this->inA();
        HrmEmployee::create(['employee_number' => 'L1', 'first_name' => 'Ayrılmış', 'last_name' => 'Kişi', 'status' => 'left', 'left_at' => null]);
        HrmEmployee::create(['employee_number' => 'L2', 'first_name' => 'Eskiay', 'last_name' => 'Kişi', 'status' => 'left', 'left_at' => '2026-10-15']);
        HrmEmployee::create(['employee_number' => 'L3', 'first_name' => 'Ayİçinde', 'last_name' => 'Kişi', 'status' => 'left', 'left_at' => '2026-11-10']);

        $this->as('sahip')->get($this->url('/ik/devam/puantaj?ay=2026-11'))->assertOk()
            ->assertDontSee('Ayrılmış Kişi')->assertDontSee('Eskiay Kişi')->assertSee('Ayİçinde Kişi')
            ->assertSee('devamsızlık hesaplanmadı');
    }

    public function test_puantaj_ekrani_ve_dis_aktarim_yetkiye_baglidir(): void
    {
        $this->entry($this->other, '2026-11-02 09:00', '2026-11-02 18:00');

        $this->as('ik')->get($this->url('/ik/devam/puantaj?ay=2026-11&personel='.$this->other->id))->assertOk()->assertSee('Oya');

        $csv = $this->as('ik')->get($this->url('/ik/devam/puantaj/disa-aktar?ay=2026-11'))->assertOk();
        $this->assertStringContainsString('P2', $csv->streamedContent());

        // personel kendi satırını görür ama dışa aktaramaz
        $html = $this->as('personel')->get($this->url('/ik/devam/puantaj?ay=2026-11'))->assertOk()->getContent();
        $this->assertStringContainsString('Pınar', $html);
        $this->assertStringNotContainsString('Oya', $html);
        $this->as('personel')->get($this->url('/ik/devam/puantaj/disa-aktar?ay=2026-11'))->assertForbidden();
    }

    public function test_calisma_duzeni_atamasi_puantaji_degistirir(): void
    {
        $this->as('ik')->post($this->url('/ik/devam/duzenler'), [
            'name' => 'Yarım gün', 'work_days' => [1, 2, 3, 4, 5], 'start_time' => '10:00', 'end_time' => '14:00', 'break_minutes' => 0, 'grace_minutes' => 5,
        ])->assertRedirect();

        $this->inA();
        $s = HrmWorkSchedule::where('name', 'Yarım gün')->firstOrFail();

        $this->as('ik')->post($this->url('/ik/devam/duzenler/atama'), [
            'target_type' => 'employee', 'target_id' => $this->other->id, 'schedule_id' => $s->id, 'valid_from' => '2026-01-01',
        ])->assertRedirect();

        $this->inA();
        $t = Timesheet::build(collect([$this->other]), Carbon::create(2026, 11, 1), false)[$this->other->id]['totals'];
        $this->assertSame(21 * 240, $t['expected']);

        // diğer personel varsayılanda kalır
        $t2 = Timesheet::build(collect([$this->pers]), Carbon::create(2026, 11, 1), false)[$this->pers->id]['totals'];
        $this->assertSame(21 * 480, $t2['expected']);
    }

    public function test_duzen_adi_tekil_ve_gecersiz_saat_reddedilir(): void
    {
        $base = ['work_days' => [1, 2, 3], 'start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 60, 'grace_minutes' => 10];

        $this->as('ik')->post($this->url('/ik/devam/duzenler'), $base + ['name' => 'Standart (Pzt–Cum 09:00–18:00)'])->assertSessionHasErrors('name');
        $this->as('ik')->post($this->url('/ik/devam/duzenler'), array_merge($base, ['name' => 'Kısa', 'end_time' => '09:30', 'break_minutes' => 60]))->assertSessionHasErrors('end_time');
        $this->as('ik')->post($this->url('/ik/devam/duzenler'), array_merge($base, ['name' => 'Günsüz', 'work_days' => []]))->assertSessionHasErrors('work_days');
    }

    public function test_varsayilan_duzen_pasif_yapilamaz_ve_varsayilan_degisebilir(): void
    {
        $this->inA();
        $def = HrmWorkSchedule::where('is_default', true)->firstOrFail();
        $this->as('ik')->put($this->url("/ik/devam/duzenler/{$def->id}/durum"))->assertSessionHasErrors('schedule');

        $this->as('ik')->post($this->url('/ik/devam/duzenler'), ['name' => 'Gece', 'work_days' => [1, 2, 3, 4, 5], 'start_time' => '22:00', 'end_time' => '06:00', 'break_minutes' => 30, 'grace_minutes' => 10])->assertRedirect();
        $this->inA();
        $night = HrmWorkSchedule::where('name', 'Gece')->firstOrFail();
        $this->assertTrue($night->isOvernight());

        $this->as('ik')->put($this->url("/ik/devam/duzenler/{$night->id}/varsayilan"))->assertRedirect();
        $this->inA();
        $this->assertTrue((bool) $night->fresh()->is_default);
        $this->assertFalse((bool) $def->fresh()->is_default);
        $this->assertSame(1, HrmWorkSchedule::where('is_default', true)->count());
    }

    public function test_personel_calisma_duzenlerini_goremez(): void
    {
        $this->as('personel')->get($this->url('/ik/devam/duzenler'))->assertForbidden();
        $this->as('personel')->post($this->url('/ik/devam/duzenler'), ['name' => 'X', 'work_days' => [1], 'start_time' => '09:00', 'end_time' => '17:00'])->assertForbidden();
    }

    public function test_fazla_mesai_talebi_ve_onayi(): void
    {
        $this->as('personel')->post($this->url('/ik/devam/fazla-mesai'), [
            'employee_id' => $this->pers->id, 'work_date' => '2026-11-03', 'minutes' => 90, 'reason' => 'Teslim',
        ])->assertRedirect();

        $this->inA();
        $r = HrmOvertimeRequest::where('employee_id', $this->pers->id)->firstOrFail();
        $this->assertSame('pending', $r->status);

        $this->as('personel')->post($this->url("/ik/devam/fazla-mesai/{$r->id}/onayla"))->assertForbidden();

        $this->as('ik')->post($this->url("/ik/devam/fazla-mesai/{$r->id}/reddet"), ['decision_note' => ''])->assertSessionHasErrors('decision_note');
        $this->as('ik')->post($this->url("/ik/devam/fazla-mesai/{$r->id}/onayla"))->assertRedirect();
        $this->inA();
        $this->assertSame('approved', $r->fresh()->status);

        // sonuçlanmış talep tekrar işlenemez
        $this->as('ik')->post($this->url("/ik/devam/fazla-mesai/{$r->id}/reddet"), ['decision_note' => 'x'])->assertSessionHasErrors('overtime');
    }

    public function test_ozellik_anahtarlari_kapatilinca_ekranlar_404_verir(): void
    {
        $this->inA();
        HrmSetting::firstOrFail()->update(['features' => ['devam.fazla_mesai' => false, 'devam.puantaj' => false]]);

        $this->as('ik')->get($this->url('/ik/devam/fazla-mesai'))->assertNotFound();
        $this->as('ik')->get($this->url('/ik/devam/puantaj'))->assertNotFound();
        $this->as('ik')->get($this->url('/ik/devam'))->assertOk();
    }

    public function test_modul_kapaliyken_404_verir_ve_kayitlar_silinmez(): void
    {
        $e = $this->entry($this->other, '2026-11-02 09:00', '2026-11-02 18:00');
        $this->inA();
        HrmSetting::firstOrFail()->update(['modules' => ['personel' => true, 'organizasyon' => true, 'devam' => false]]);

        $this->as('sahip')->get($this->url('/ik/devam'))->assertNotFound();
        $this->inA();
        $this->assertNotNull(HrmTimeEntry::find($e->id));
    }

    public function test_firmalar_birbirinin_devam_verisini_goremez(): void
    {
        $this->inB();
        $bEmp = HrmEmployee::create(['employee_number' => 'B1', 'first_name' => 'Burak', 'last_name' => 'Başka']);
        $bEntry = HrmTimeEntry::create(['employee_id' => $bEmp->id, 'work_date' => '2026-11-02', 'clock_in' => '2026-11-02 09:00', 'clock_out' => '2026-11-02 18:00', 'source' => 'manual', 'status' => 'pending']);
        $bOver = HrmOvertimeRequest::create(['employee_id' => $bEmp->id, 'work_date' => '2026-11-02', 'minutes' => 60, 'status' => 'pending']);
        $bSchedule = HrmWorkSchedule::create(['name' => 'B düzeni', 'work_days' => [1], 'start_time' => '08:00', 'end_time' => '16:00', 'break_minutes' => 0, 'grace_minutes' => 0, 'is_default' => false, 'is_active' => true]);

        $html = $this->as('ik')->get($this->url('/ik/devam?baslangic=2026-11-01&bitis=2026-11-30'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Burak', $html);

        $this->as('ik')->get($this->url("/ik/devam/kayitlar/{$bEntry->id}/duzenle"))->assertNotFound();
        $this->as('ik')->post($this->url("/ik/devam/kayitlar/{$bEntry->id}/onayla"))->assertNotFound();
        $this->as('ik')->post($this->url("/ik/devam/fazla-mesai/{$bOver->id}/onayla"))->assertNotFound();
        $this->as('ik')->put($this->url("/ik/devam/duzenler/{$bSchedule->id}/varsayilan"))->assertNotFound();
        $this->as('ik')->put($this->url("/ik/devam/duzenler/{$bSchedule->id}"), ['name' => 'Ele geçti', 'work_days' => [1], 'start_time' => '08:00', 'end_time' => '16:00'])->assertNotFound();

        // B'nin personeline A'dan elle kayıt girilemez
        $this->as('ik')->post($this->url('/ik/devam/kayitlar'), ['employee_id' => $bEmp->id, 'clock_in' => '2026-11-04 09:00', 'clock_out' => '2026-11-04 18:00', 'note' => 'x'])->assertSessionHasErrors('employee_id');

        // A'nın düzeni B personeline atanamaz
        $this->inA();
        $aSchedule = HrmWorkSchedule::where('is_default', true)->firstOrFail();
        $this->as('ik')->post($this->url('/ik/devam/duzenler/atama'), ['target_type' => 'employee', 'target_id' => $bEmp->id, 'schedule_id' => $aSchedule->id, 'valid_from' => '2026-01-01'])->assertSessionHasErrors('target_id');
        $this->inA();
        $this->assertSame(0, HrmScheduleAssignment::count());

        $this->inB();
        $this->assertSame('pending', $bEntry->fresh()->status);
        $this->assertSame('B düzeni', $bSchedule->fresh()->name);
    }

    public function test_kendi_giris_cikisi_diger_firmanin_kullanicisini_etkilemez(): void
    {
        $this->as('bsahip')->post($this->url('/ik/devam/giris', 'firmab'))->assertSessionHasErrors('clock');
        $this->inA();
        $this->assertSame(0, HrmTimeEntry::count());
    }
}
