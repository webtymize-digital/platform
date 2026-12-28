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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmEmployeeHistory;
use Modules\Hrm\Models\HrmPosition;
use Modules\Hrm\Models\HrmRole;
use Modules\Hrm\Models\HrmRoleAssignment;
use Tests\TestCase;

/** Modül 1 - Personel: kayıt, geçmiş, kapsam, alan yetkileri, durum işlemleri ve A/B izolasyonu. */
class EmployeeTest extends TestCase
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
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'hrm', 'starts_at' => now()->subDay()->toDateString()]);
        }

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'ik' => [$this->a, 'member', 'manager'],        // İK yöneticisi (ürün rolünden)
            'mudur' => [$this->a, 'member', 'staff'],       // özel rol atanacak
            'personel' => [$this->a, 'member', 'staff'],    // Personel rolü
            'hesapsiz' => [$this->a, 'member', 'manager'],
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => $productRole]);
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

    private function inB(): void
    {
        app(CurrentOrganization::class)->set($this->b);
    }

    private function emp(array $attrs = []): HrmEmployee
    {
        static $n = 0;
        $n++;

        return HrmEmployee::create($attrs + ['employee_number' => 'T'.$n, 'first_name' => 'Ad'.$n, 'last_name' => 'Soyad'.$n]);
    }

    /** Özel rol oluşturup kullanıcıya atar (hazır roller oluşsun diye önce /ik açılır). */
    private function giveRole(string $user, string $name, string $scope, array $permissions): HrmRole
    {
        $this->as('sahip')->get($this->url('/ik'))->assertOk();
        $this->inA();
        $role = HrmRole::create(['name' => $name, 'scope' => $scope, 'permissions' => $permissions]);
        HrmRoleAssignment::create(['membership_id' => $this->m[$user]->id, 'hrm_role_id' => $role->id]);

        return $role;
    }

    // ── Oluşturma, numara, geçmiş ──

    public function test_personel_olusur_otomatik_numara_ve_ilk_atama_gecmisi(): void
    {
        $this->inA();
        $dept = HrmDepartment::create(['name' => 'Yazılım']);
        $pos = HrmPosition::create(['name' => 'Müdür']);

        $this->as('sahip')->post($this->url('/ik/personel'), [
            'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'hire_date' => '2026-12-01', 'department_id' => $dept->id, 'position_id' => $pos->id, 'email' => 'ayse@firma.com',
        ])->assertRedirect();
        $this->as('sahip')->post($this->url('/ik/personel'), ['first_name' => 'Burak', 'last_name' => 'Kaya'])->assertRedirect();

        $this->inA();
        $this->assertSame(['P00001', 'P00002'], HrmEmployee::orderBy('id')->pluck('employee_number')->all());

        $ayse = HrmEmployee::where('first_name', 'Ayşe')->firstOrFail();
        $this->assertSame('active', $ayse->status);
        $fields = HrmEmployeeHistory::where('employee_id', $ayse->id)->pluck('field')->sort()->values()->all();
        $this->assertSame(['department', 'position', 'status'], $fields);

        $this->assertDatabaseHas('audit_logs', ['organization_id' => $this->a->id, 'action' => 'hrm.employee_changed', 'actor_id' => $this->u['sahip']->id]);
        $this->as('sahip')->get($this->url('/ik/personel/'.$ayse->id))->assertOk()->assertSee('Ayşe Yılmaz')->assertSee('Yazılım');
    }

    public function test_elle_numara_modunda_numara_zorunlu_ve_benzersiz(): void
    {
        $this->as('sahip')->put($this->url('/ik/ayarlar'), ['modules' => ['personel', 'organizasyon'], 'personnel_number_mode' => 'manual'])->assertRedirect();

        $this->as('sahip')->post($this->url('/ik/personel'), ['first_name' => 'A', 'last_name' => 'B'])->assertSessionHasErrors('employee_number');
        $this->as('sahip')->post($this->url('/ik/personel'), ['first_name' => 'A', 'last_name' => 'B', 'employee_number' => 'SİCİL-7'])->assertRedirect();
        $this->as('sahip')->post($this->url('/ik/personel'), ['first_name' => 'C', 'last_name' => 'D', 'employee_number' => 'SİCİL-7'])->assertSessionHasErrors('employee_number');

        $this->inA();
        $this->assertSame(1, HrmEmployee::count());
    }

    public function test_otomatik_numara_elle_girilmis_numarayla_cakismaz(): void
    {
        $this->inA();
        $this->emp(['employee_number' => 'P00001']);

        $this->as('sahip')->post($this->url('/ik/personel'), ['first_name' => 'Yeni', 'last_name' => 'Kişi'])->assertRedirect();

        $this->inA();
        $this->assertSame('P00002', HrmEmployee::where('first_name', 'Yeni')->value('employee_number'));
    }

    public function test_guncelleme_yalnizca_degisen_alanlari_gecmise_yazar(): void
    {
        $this->inA();
        $d1 = HrmDepartment::create(['name' => 'Satış']);
        $d2 = HrmDepartment::create(['name' => 'Yazılım']);
        $e = $this->emp(['department_id' => $d1->id, 'first_name' => 'Ali', 'last_name' => 'Veli']);

        $this->as('sahip')->put($this->url('/ik/personel/'.$e->id), [
            'first_name' => 'Ali', 'last_name' => 'Veli', 'department_id' => $d1->id, 'effective_date' => '2026-12-10',
        ])->assertRedirect();
        $this->inA();
        $this->assertSame(0, HrmEmployeeHistory::where('employee_id', $e->id)->count());   // değişmedi → geçmiş yok

        $this->as('sahip')->put($this->url('/ik/personel/'.$e->id), [
            'first_name' => 'Ali', 'last_name' => 'Veli', 'department_id' => $d2->id, 'effective_date' => '2026-12-15',
        ])->assertRedirect();

        $this->inA();
        $h = HrmEmployeeHistory::where('employee_id', $e->id)->get();
        $this->assertCount(1, $h);
        $this->assertSame('department', $h[0]->field);
        $this->assertSame('Satış', $h[0]->from_label);
        $this->assertSame('Yazılım', $h[0]->to_label);
        $this->assertSame('2026-12-15', $h[0]->effective_date->toDateString());

        // Departman sonradan yeniden adlandırılsa da geçmişteki ad korunur
        $d1->update(['name' => 'Satış ve Pazarlama']);
        $this->assertSame('Satış', $h[0]->fresh()->from_label);
    }

    // ── Alan yetkileri ──

    public function test_kimlik_no_sifreli_saklanir_maskeli_gosterilir_islem_kaydina_yazilmaz(): void
    {
        $this->as('sahip')->post($this->url('/ik/personel'), ['first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'national_id' => '12345678901'])->assertRedirect();

        $this->inA();
        $e = HrmEmployee::firstOrFail();
        $this->assertSame('12345678901', $e->national_id);
        $this->assertNotSame('12345678901', DB::table('hrm_employees')->where('id', $e->id)->value('national_id'));   // veritabanında şifreli

        $this->as('sahip')->get($this->url('/ik/personel/'.$e->id))->assertOk()->assertSee('</span>8901</td>', false)->assertDontSee('12345678901');

        $this->as('sahip')->put($this->url('/ik/personel/'.$e->id), ['first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'national_id' => '99999999999'])->assertRedirect();
        $this->assertStringNotContainsString('12345678901', json_encode(DB::table('audit_logs')->get()));
        $this->assertStringNotContainsString('99999999999', json_encode(DB::table('audit_logs')->get()));
    }

    public function test_ik_yoneticisi_personel_kaydini_goruntuler_ama_guncelleyemez_sahip_guncelleyebilir(): void
    {
        $this->inA();
        $e = $this->emp(['first_name' => 'Aynur', 'last_name' => 'Kayıt', 'phone' => '0555 000 00 00']);

        // HRM'de "Yönetici" seçilen kullanıcı (İK sorumlusu): tüm personeli görür
        $this->as('ik')->get($this->url('/ik/personel'))->assertOk()->assertSee('Aynur Kayıt');
        $this->as('ik')->get($this->url('/ik/personel/'.$e->id))->assertOk()->assertDontSee('/duzenle');

        // ... ama hiçbir personel kaydını düzenleyemez
        $this->as('ik')->get($this->url('/ik/personel/'.$e->id.'/duzenle'))->assertForbidden();
        $this->as('ik')->put($this->url('/ik/personel/'.$e->id), ['first_name' => 'Değişti', 'last_name' => 'Kayıt'])->assertForbidden();
        $this->inA();
        $this->assertSame('Aynur', $e->fresh()->first_name);

        // Firma sahibi/yöneticisi düzenleyebilir
        $this->as('sahip')->get($this->url('/ik/personel/'.$e->id.'/duzenle'))->assertOk();
    }

    public function test_kimlik_ve_iletisim_yetkisi_olmayan_goremez_yazamaz(): void
    {
        $this->inA();
        $e = $this->emp(['first_name' => 'Gizli', 'last_name' => 'Kişi', 'national_id' => '55555555555', 'phone' => '0555 111 22 33', 'email' => 'gizli@firma.com']);

        // Yalnızca görüntüleme/düzenleme yetkisi olan özel rol: kimlik ve iletişim yetkisi yok
        $this->giveRole('mudur', 'Sınırlı', 'all', ['personel.view', 'personel.update']);

        $this->as('mudur')->get($this->url('/ik/personel/'.$e->id))->assertOk()
            ->assertSee('Gizli Kişi')->assertDontSee('5555')->assertDontSee('0555 111 22 33')->assertDontSee('gizli@firma.com');
        $this->as('mudur')->get($this->url('/ik/personel'))->assertOk()->assertDontSee('gizli@firma.com');
        $this->as('mudur')->get($this->url('/ik/personel/'.$e->id.'/duzenle'))->assertOk()->assertDontSee('name="national_id"', false)->assertDontSee('name="phone"', false);

        $this->as('mudur')->put($this->url('/ik/personel/'.$e->id), ['first_name' => 'Gizli', 'last_name' => 'Kişi', 'national_id' => '1', 'phone' => '0', 'email' => 'x@y.com'])->assertRedirect();

        $this->inA();
        $fresh = $e->fresh();
        $this->assertSame('55555555555', $fresh->national_id);
        $this->assertSame('0555 111 22 33', $fresh->phone);
        $this->assertSame('gizli@firma.com', $fresh->email);
    }

    // ── Kapsam (kayıt bazlı yetki) ──

    public function test_departman_kapsamli_rol_yalnizca_kendi_departmanini_ve_altini_gorur(): void
    {
        $this->inA();
        $ust = HrmDepartment::create(['name' => 'Yazılım']);
        $alt = HrmDepartment::create(['name' => 'Mobil', 'parent_id' => $ust->id]);
        $diger = HrmDepartment::create(['name' => 'Satış']);

        $ben = $this->emp(['first_name' => 'Müdür', 'last_name' => 'Ben', 'department_id' => $ust->id, 'membership_id' => $this->m['mudur']->id]);
        $ekip = $this->emp(['first_name' => 'Ekip', 'last_name' => 'Arkadaşı', 'department_id' => $ust->id]);
        $altEkip = $this->emp(['first_name' => 'Alt', 'last_name' => 'Ekipçi', 'department_id' => $alt->id]);
        $baska = $this->emp(['first_name' => 'Başka', 'last_name' => 'Departman', 'department_id' => $diger->id]);

        $this->giveRole('mudur', 'Dept müdürü', 'department', ['personel.view', 'personel.update']);
        $this->inA();

        $this->as('mudur')->get($this->url('/ik/personel'))->assertOk()
            ->assertSee('Ekip Arkadaşı')->assertSee('Alt Ekipçi')->assertDontSee('Başka Departman');

        $this->as('mudur')->get($this->url('/ik/personel/'.$altEkip->id))->assertOk();
        $this->as('mudur')->get($this->url('/ik/personel/'.$baska->id))->assertNotFound();
        $this->as('mudur')->put($this->url('/ik/personel/'.$baska->id), ['first_name' => 'X', 'last_name' => 'Y'])->assertNotFound();
        $this->as('mudur')->get($this->url('/ik/personel/'.$baska->id.'/duzenle'))->assertNotFound();
    }

    public function test_kapsami_tum_personel_olmayan_ekleyemez_is_alanlarini_degistiremez(): void
    {
        $this->inA();
        $dept = HrmDepartment::create(['name' => 'Yazılım']);
        $ben = $this->emp(['first_name' => 'Kendi', 'last_name' => 'Kaydım', 'membership_id' => $this->m['personel']->id]);

        $this->giveRole('personel', 'Kendi kaydı', 'self', ['personel.view', 'personel.update', 'personel.create']);

        $this->as('personel')->post($this->url('/ik/personel'), ['first_name' => 'Yeni', 'last_name' => 'Kayıt'])->assertForbidden();
        $this->as('personel')->get($this->url('/ik/personel/yeni'))->assertForbidden();

        // Kendi kaydını görüp kişisel alanlarını düzenleyebilir ama departmanını/hesap bağını değiştiremez
        $this->as('personel')->put($this->url('/ik/personel/'.$ben->id), [
            'first_name' => 'Kendi', 'last_name' => 'Yeni Soyad', 'department_id' => $dept->id, 'hire_date' => '2020-01-01', 'manager_id' => $ben->id,
        ])->assertRedirect();

        $this->inA();
        $fresh = $ben->fresh();
        $this->assertSame('Yeni Soyad', $fresh->last_name);
        $this->assertNull($fresh->department_id);
        $this->assertNull($fresh->hire_date);

        // Durum işlemleri de kapalı
        $this->as('personel')->post($this->url('/ik/personel/'.$ben->id.'/ayrildi'), ['left_at' => '2026-12-20'])->assertForbidden();
    }

    public function test_kendi_kapsamli_kullanici_baskasini_goremez(): void
    {
        $this->inA();
        $ben = $this->emp(['first_name' => 'Kendi', 'last_name' => 'Kaydım', 'membership_id' => $this->m['mudur']->id]);
        $baska = $this->emp(['first_name' => 'Başka', 'last_name' => 'Kişi']);

        $this->giveRole('mudur', 'Kendi', 'self', ['personel.view']);

        $this->as('mudur')->get($this->url('/ik/personel'))->assertOk()->assertSee('Kendi Kaydım')->assertDontSee('Başka Kişi');
        $this->as('mudur')->get($this->url('/ik/personel/'.$baska->id))->assertNotFound();
    }

    public function test_personel_gorme_yetkisi_olmayan_modulu_acamaz(): void
    {
        $this->as('personel')->get($this->url('/ik/personel'))->assertForbidden();   // Personel rolünde personel.view yok
    }

    // ── Durum işlemleri ──

    public function test_ayrilma_yeniden_ise_alma_ve_arsiv(): void
    {
        $this->inA();
        $e = $this->emp(['first_name' => 'Ayrılan', 'last_name' => 'Kişi', 'hire_date' => '2024-01-01']);

        // Aktif personel arşivlenemez
        $this->as('sahip')->post($this->url('/ik/personel/'.$e->id.'/arsivle'))->assertSessionHasErrors('employee');

        $this->as('sahip')->post($this->url('/ik/personel/'.$e->id.'/ayrildi'), ['left_at' => '2026-12-20', 'leave_reason' => 'İstifa'])->assertRedirect();
        $this->inA();
        $this->assertSame('left', $e->fresh()->status);
        $this->assertSame('İstifa', $e->fresh()->leave_reason);
        $this->assertNotNull(HrmEmployee::find($e->id));   // kayıt silinmedi

        $this->as('sahip')->post($this->url('/ik/personel/'.$e->id.'/ayrildi'), ['left_at' => '2026-12-21'])->assertSessionHasErrors('employee');   // iki kez ayrılamaz

        // Varsayılan listede (aktifler) görünmez; "ayrılmış" filtresinde görünür
        $this->as('sahip')->get($this->url('/ik/personel'))->assertDontSee('Ayrılan Kişi');
        $this->as('sahip')->get($this->url('/ik/personel?durum=left'))->assertSee('Ayrılan Kişi');

        $this->as('sahip')->post($this->url('/ik/personel/'.$e->id.'/arsivle'))->assertRedirect();
        $this->as('sahip')->get($this->url('/ik/personel?durum=all'))->assertDontSee('Ayrılan Kişi');
        $this->as('sahip')->get($this->url('/ik/personel?durum=all&arsiv=1'))->assertSee('Ayrılan Kişi');

        $this->as('sahip')->post($this->url('/ik/personel/'.$e->id.'/yeniden-ise-al'), ['hire_date' => '2027-01-05'])->assertRedirect();
        $this->inA();
        $fresh = $e->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertNull($fresh->archived_at);
        $this->assertNull($fresh->left_at);
        $this->assertSame('2027-01-05', $fresh->hire_date->toDateString());

        // İşe giriş → ayrılış → yeniden işe alış: eski kayıtlar durur
        $statuses = HrmEmployeeHistory::where('employee_id', $e->id)->where('field', 'status')->orderBy('id')->pluck('to_label')->all();
        $this->assertSame(['Ayrıldı', 'Aktif'], $statuses);
    }

    // ── Organizasyon bağlantısı, hesap, yönetici ──

    public function test_personel_kullanilan_departman_ve_pozisyon_silinemez(): void
    {
        $this->inA();
        $dept = HrmDepartment::create(['name' => 'Yazılım']);
        $pos = HrmPosition::create(['name' => 'Müdür']);
        $this->emp(['department_id' => $dept->id, 'position_id' => $pos->id]);

        $this->as('sahip')->delete($this->url('/ik/organizasyon/departmanlar/'.$dept->id))->assertSessionHasErrors('department');
        $this->as('sahip')->delete($this->url('/ik/organizasyon/liste/pozisyonlar/'.$pos->id))->assertSessionHasErrors('name');

        $this->inA();
        $this->assertNotNull(HrmDepartment::find($dept->id));
        $this->assertNotNull(HrmPosition::find($pos->id));
    }

    public function test_hesap_baglama_benzersiz_ve_hesapsiz_personel_olur(): void
    {
        $this->inA();
        $e1 = $this->emp();
        $e2 = $this->emp();

        $this->as('sahip')->put($this->url('/ik/personel/'.$e1->id), ['first_name' => 'A', 'last_name' => 'B', 'membership_id' => $this->m['hesapsiz']->id])->assertRedirect();
        $this->as('sahip')->put($this->url('/ik/personel/'.$e2->id), ['first_name' => 'C', 'last_name' => 'D', 'membership_id' => $this->m['hesapsiz']->id])->assertSessionHasErrors('membership_id');

        $this->inA();
        $this->assertSame($this->m['hesapsiz']->id, $e1->fresh()->membership_id);
        $this->assertNull($e2->fresh()->membership_id);   // hesapsız personel geçerli

        // Hesabı kaldırmak personeli silmez
        $this->as('sahip')->put($this->url('/ik/personel/'.$e1->id), ['first_name' => 'A', 'last_name' => 'B', 'membership_id' => null])->assertRedirect();
        $this->inA();
        $this->assertNull($e1->fresh()->membership_id);
        $this->assertNotNull(HrmEmployee::find($e1->id));
    }

    public function test_yonetici_dongusu_engellenir(): void
    {
        $this->inA();
        $ust = $this->emp();
        $ast = $this->emp(['manager_id' => $ust->id]);

        $this->as('sahip')->put($this->url('/ik/personel/'.$ust->id), ['first_name' => 'U', 'last_name' => 'V', 'manager_id' => $ast->id])->assertSessionHasErrors('manager_id');
        $this->as('sahip')->put($this->url('/ik/personel/'.$ust->id), ['first_name' => 'U', 'last_name' => 'V', 'manager_id' => $ust->id])->assertSessionHasErrors('manager_id');

        $this->inA();
        $this->assertNull($ust->fresh()->manager_id);
    }

    public function test_departman_yoneticisi_secilir_ve_bir_kisi_birden_fazla_departmani_yonetebilir(): void
    {
        $this->inA();
        $e = $this->emp();
        $d1 = HrmDepartment::create(['name' => 'Yazılım']);
        $d2 = HrmDepartment::create(['name' => 'Satış']);

        foreach ([$d1, $d2] as $d) {
            $this->as('sahip')->put($this->url('/ik/organizasyon/departmanlar/'.$d->id), ['name' => $d->name, 'manager_id' => $e->id, 'is_active' => 1])->assertRedirect();
        }

        $this->inA();
        $this->assertSame([$e->id, $e->id], HrmDepartment::orderBy('id')->pluck('manager_id')->all());
    }

    // ── Liste, arama, dışa aktarma ──

    public function test_arama_ve_filtre(): void
    {
        $this->inA();
        $d = HrmDepartment::create(['name' => 'Yazılım']);
        $this->emp(['first_name' => 'Zeynep', 'last_name' => 'Arslan', 'department_id' => $d->id, 'email' => 'zeynep@firma.com']);
        $this->emp(['first_name' => 'Mehmet', 'last_name' => 'Demir']);

        $this->as('sahip')->get($this->url('/ik/personel?q=zeyn'))->assertSee('Zeynep Arslan')->assertDontSee('Mehmet Demir');
        $this->as('sahip')->get($this->url('/ik/personel?q=zeynep@firma'))->assertSee('Zeynep Arslan');   // e-posta yetkisi var
        $this->as('sahip')->get($this->url('/ik/personel?departman='.$d->id))->assertSee('Zeynep Arslan')->assertDontSee('Mehmet Demir');
        $this->as('sahip')->get($this->url('/ik/personel?q=%25'))->assertDontSee('Zeynep Arslan');   // joker karakter metin sayılır
    }

    public function test_disa_aktarma_yetkiye_gore_alan_icerir_ve_formul_etkisizlestirir(): void
    {
        $this->inA();
        $this->emp(['first_name' => '=HYPERLINK("x")', 'last_name' => 'Test', 'national_id' => '11111111111', 'phone' => '0555', 'email' => 'a@b.com']);

        $csv = $this->as('sahip')->get($this->url('/ik/personel/disa-aktar'))->assertOk()->streamedContent();
        $this->assertStringContainsString('11111111111', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(";=HYPERLINK", $csv);
        $this->assertDatabaseHas('audit_logs', ['organization_id' => $this->a->id, 'action' => 'hrm.employee_exported']);

        // Kimlik ve iletişim yetkisi olmayan, dışa aktarma yetkisi olan rol: bu alanlar CSV'de yok
        $this->giveRole('mudur', 'Dışa aktaran', 'all', ['personel.view', 'personel.export']);
        $csv2 = $this->as('mudur')->get($this->url('/ik/personel/disa-aktar'))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('11111111111', $csv2);
        $this->assertStringNotContainsString('a@b.com', $csv2);

        // Dışa aktarma yetkisi olmayan indiremez
        $this->giveRole('personel', 'Sadece görüntüleyen', 'all', ['personel.view']);
        $this->as('personel')->get($this->url('/ik/personel/disa-aktar'))->assertForbidden();
    }

    // ── Fotoğraf ──

    public function test_fotograf_yuklenir_yetkiliye_gosterilir_gecersiz_dosya_reddedilir(): void
    {
        $this->inA();
        $e = $this->emp();

        $this->as('sahip')->put($this->url('/ik/personel/'.$e->id), ['first_name' => 'F', 'last_name' => 'G', 'photo' => UploadedFile::fake()->create('belge.pdf', 50, 'application/pdf')])->assertSessionHasErrors('photo');

        $this->as('sahip')->put($this->url('/ik/personel/'.$e->id), ['first_name' => 'F', 'last_name' => 'G', 'photo' => UploadedFile::fake()->image('foto.jpg', 200, 200)])->assertRedirect();
        $this->inA();
        $this->assertNotNull($e->fresh()->photo_file_id);

        $res = $this->as('sahip')->get($this->url('/ik/personel/'.$e->id.'/fotograf'))->assertOk();
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));

        // Başka firmanın kullanıcısı göremez
        $this->as('bsahip')->get($this->url('/ik/personel/'.$e->id.'/fotograf', 'firmab'))->assertNotFound();
    }

    // ── A/B izolasyonu (Modules/README kural 10) ──

    public function test_a_firmasi_b_firmasinin_personelini_goremez_degistiremez(): void
    {
        $this->inB();
        $bDept = HrmDepartment::create(['name' => 'B Departmanı']);
        $b = $this->emp(['first_name' => 'Gizli', 'last_name' => 'BPersonel', 'national_id' => '77777777777', 'email' => 'gizli@b.com', 'department_id' => $bDept->id]);
        $bUser = $this->m['bsahip'];

        // Liste, arama, profil, düzenleme, durum işlemleri, fotoğraf, dışa aktarma
        $this->as('sahip')->get($this->url('/ik/personel'))->assertOk()->assertDontSee('BPersonel');
        $this->as('sahip')->get($this->url('/ik/personel?q=BPersonel&durum=all'))->assertSee('Kayıt bulunamadı')->assertDontSee('Gizli BPersonel');
        $this->as('sahip')->get($this->url('/ik/personel?q=gizli@b.com&durum=all'))->assertSee('Kayıt bulunamadı')->assertDontSee('Gizli BPersonel');
        $this->as('sahip')->get($this->url('/ik/personel/'.$b->id))->assertNotFound();
        $this->as('sahip')->get($this->url('/ik/personel/'.$b->id.'/duzenle'))->assertNotFound();
        $this->as('sahip')->put($this->url('/ik/personel/'.$b->id), ['first_name' => 'Ele', 'last_name' => 'Geçti'])->assertNotFound();
        $this->as('sahip')->post($this->url('/ik/personel/'.$b->id.'/ayrildi'), ['left_at' => '2026-12-20'])->assertNotFound();
        $this->as('sahip')->post($this->url('/ik/personel/'.$b->id.'/yeniden-ise-al'), ['hire_date' => '2026-12-20'])->assertNotFound();
        $this->as('sahip')->post($this->url('/ik/personel/'.$b->id.'/arsivle'))->assertNotFound();
        $this->as('sahip')->get($this->url('/ik/personel/'.$b->id.'/fotograf'))->assertNotFound();

        $csv = $this->as('sahip')->get($this->url('/ik/personel/disa-aktar'))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('BPersonel', $csv);
        $this->assertStringNotContainsString('77777777777', $csv);

        // A'da kayıt oluştururken B'nin departmanı, yöneticisi, hesabı kullanılamaz
        $this->as('sahip')->post($this->url('/ik/personel'), ['first_name' => 'A', 'last_name' => 'B', 'department_id' => $bDept->id])->assertSessionHasErrors('department_id');
        $this->as('sahip')->post($this->url('/ik/personel'), ['first_name' => 'A', 'last_name' => 'B', 'manager_id' => $b->id])->assertSessionHasErrors('manager_id');
        $this->as('sahip')->post($this->url('/ik/personel'), ['first_name' => 'A', 'last_name' => 'B', 'membership_id' => $bUser->id])->assertSessionHasErrors('membership_id');

        // B'nin kaydı değişmedi
        $this->inB();
        $fresh = $b->fresh();
        $this->assertSame('Gizli', $fresh->first_name);
        $this->assertSame('active', $fresh->status);
        $this->assertNull($fresh->archived_at);

        $this->inA();
        $this->assertSame(0, HrmEmployee::count());
    }

    public function test_ayni_personel_numarasi_iki_firmada_serbest_sayac_ayri(): void
    {
        $this->as('sahip')->post($this->url('/ik/personel'), ['first_name' => 'A', 'last_name' => 'Firma'])->assertRedirect();
        $this->as('bsahip')->post($this->url('/ik/personel', 'firmab'), ['first_name' => 'B', 'last_name' => 'Firma'])->assertRedirect();

        $numbers = HrmEmployee::withoutGlobalScopes()->orderBy('organization_id')->pluck('employee_number')->all();
        $this->assertSame(['P00001', 'P00001'], $numbers);
    }

    public function test_baska_firmanin_gecmisi_gorunmez(): void
    {
        $this->as('bsahip')->post($this->url('/ik/personel', 'firmab'), ['first_name' => 'Gizli', 'last_name' => 'BKişisi'])->assertRedirect();
        $this->inB();
        $bId = HrmEmployee::value('id');

        $this->as('sahip')->get($this->url('/ik/personel/'.$bId))->assertNotFound();
        $this->inA();
        $this->assertSame(0, HrmEmployeeHistory::count());
    }
}
