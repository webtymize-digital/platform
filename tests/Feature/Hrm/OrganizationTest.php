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
use Modules\Hrm\Models\HrmBranch;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmJobTitle;
use Modules\Hrm\Models\HrmPosition;
use Modules\Hrm\Models\HrmRole;
use Modules\Hrm\Models\HrmRoleAssignment;
use Modules\Hrm\Models\HrmSetting;
use Tests\TestCase;

/** Modül 2 - Organizasyon: departman ağacı, pozisyon/unvan/şube, şema, geçmiş ve A/B izolasyonu. */
class OrganizationTest extends TestCase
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
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'hrm', 'starts_at' => now()->subDay()->toDateString()]);
        }

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'ikpers' => [$this->a, 'member', 'staff'],
            'personel' => [$this->a, 'member', 'staff'],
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

    /** "ikpers" kullanıcısına İK personeli rolünü verir (ekleyip düzenler, silemez). */
    private function giveIkPersoneli(): void
    {
        $this->as('sahip')->get($this->url('/ik'))->assertOk();   // hazır roller oluşsun
        $this->inA();
        HrmRoleAssignment::create(['membership_id' => $this->m['ikpers']->id, 'hrm_role_id' => HrmRole::where('system_key', 'ik_personeli')->value('id')]);
    }

    public function test_departman_agaci_olusur_ve_sirali_listelenir(): void
    {
        $this->as('sahip')->post($this->url('/ik/organizasyon/departmanlar'), ['name' => 'Yazılım'])->assertRedirect();
        $this->inA();
        $yazilim = HrmDepartment::where('name', 'Yazılım')->firstOrFail();

        $this->as('sahip')->post($this->url('/ik/organizasyon/departmanlar'), ['name' => 'Mobil', 'parent_id' => $yazilim->id])->assertRedirect();
        $this->as('sahip')->post($this->url('/ik/organizasyon/departmanlar'), ['name' => 'Satış'])->assertRedirect();

        $this->inA();
        $this->assertSame(['Satış', 'Yazılım', 'Mobil'], HrmDepartment::tree()->pluck('name')->all());
        $this->assertSame([0, 0, 1], HrmDepartment::tree()->pluck('depth')->all());

        $this->as('sahip')->get($this->url('/ik/organizasyon'))->assertOk()->assertSee('Mobil')->assertSee('Yazılım');
        $this->as('sahip')->get($this->url('/ik/organizasyon/sema'))->assertOk()->assertSee('Mobil');
    }

    public function test_sema_departmandan_sagdaki_aktif_personele_akar(): void
    {
        $this->inA();
        $d = \Modules\Hrm\Models\HrmDepartment::create(['name' => 'Yazilim Takimi', 'is_active' => true]);
        \Modules\Hrm\Models\HrmEmployee::create(['employee_number' => 'S1', 'first_name' => 'Aktif', 'last_name' => 'Kisi', 'department_id' => $d->id]);
        \Modules\Hrm\Models\HrmEmployee::create(['employee_number' => 'S2', 'first_name' => 'Ayrilmis', 'last_name' => 'Kisi', 'department_id' => $d->id, 'status' => 'left']);

        $this->as('sahip')->get($this->url('/ik/organizasyon/sema'))->assertOk()
            ->assertSee('Yazilim Takimi')->assertSee('org-arrow', false)->assertSee('Aktif Kisi')->assertDontSee('Ayrilmis Kisi');
    }

    public function test_ayni_ust_departmanin_altinda_ayni_ad_olmaz(): void
    {
        $this->as('sahip')->post($this->url('/ik/organizasyon/departmanlar'), ['name' => 'Yazılım'])->assertRedirect();
        $this->as('sahip')->post($this->url('/ik/organizasyon/departmanlar'), ['name' => 'Yazılım'])->assertSessionHasErrors('name');

        $this->inA();
        $this->assertSame(1, HrmDepartment::where('name', 'Yazılım')->count());
    }

    public function test_departman_kendi_altina_tasinamaz(): void
    {
        $this->inA();
        $ust = HrmDepartment::create(['name' => 'Üst']);
        $alt = HrmDepartment::create(['name' => 'Alt', 'parent_id' => $ust->id]);
        $torun = HrmDepartment::create(['name' => 'Torun', 'parent_id' => $alt->id]);

        $this->as('sahip')->put($this->url('/ik/organizasyon/departmanlar/'.$ust->id), ['name' => 'Üst', 'parent_id' => $torun->id, 'is_active' => 1])->assertSessionHasErrors('parent_id');
        $this->as('sahip')->put($this->url('/ik/organizasyon/departmanlar/'.$ust->id), ['name' => 'Üst', 'parent_id' => $ust->id, 'is_active' => 1])->assertSessionHasErrors('parent_id');

        $this->inA();
        $this->assertNull($ust->fresh()->parent_id);
    }

    public function test_alt_departmani_olan_departman_silinemez(): void
    {
        $this->inA();
        $ust = HrmDepartment::create(['name' => 'Üst']);
        HrmDepartment::create(['name' => 'Alt', 'parent_id' => $ust->id]);

        $this->as('sahip')->delete($this->url('/ik/organizasyon/departmanlar/'.$ust->id))->assertSessionHasErrors('department');
        $this->inA();
        $this->assertNotNull(HrmDepartment::find($ust->id));

        // Alt silinince üst de silinebilir
        $this->as('sahip')->delete($this->url('/ik/organizasyon/departmanlar/'.HrmDepartment::where('name', 'Alt')->value('id')))->assertRedirect();
        $this->as('sahip')->delete($this->url('/ik/organizasyon/departmanlar/'.$ust->id))->assertRedirect();
        $this->inA();
        $this->assertSame(0, HrmDepartment::count());
    }

    public function test_departman_pasif_yapilir_ve_duzenlenir(): void
    {
        $this->inA();
        $d = HrmDepartment::create(['name' => 'Satış']);

        $this->as('sahip')->put($this->url('/ik/organizasyon/departmanlar/'.$d->id.'/durum'))->assertRedirect();
        $this->inA();
        $this->assertFalse($d->fresh()->is_active);

        $this->as('sahip')->put($this->url('/ik/organizasyon/departmanlar/'.$d->id), ['name' => 'Satış ve Pazarlama', 'is_active' => 1])->assertRedirect();
        $this->inA();
        $this->assertSame('Satış ve Pazarlama', $d->fresh()->name);
        $this->assertTrue($d->fresh()->is_active);
    }

    public function test_pozisyon_unvan_ve_sube_ayri_listelerdir(): void
    {
        $this->as('sahip')->post($this->url('/ik/organizasyon/liste/pozisyonlar'), ['name' => 'Yazılım Müdürü'])->assertRedirect();
        $this->as('sahip')->post($this->url('/ik/organizasyon/liste/unvanlar'), ['name' => 'Kıdemli Geliştirici'])->assertRedirect();
        $this->as('sahip')->post($this->url('/ik/organizasyon/liste/subeler'), ['name' => 'İzmir Merkez', 'city' => 'İzmir', 'address' => 'Konak'])->assertRedirect();

        $this->inA();
        $this->assertSame(['Yazılım Müdürü'], HrmPosition::pluck('name')->all());
        $this->assertSame(['Kıdemli Geliştirici'], HrmJobTitle::pluck('name')->all());
        $this->assertSame('İzmir', HrmBranch::first()->city);

        // Aynı adla ikinci kayıt reddedilir; farklı listede aynı ad serbest
        $this->as('sahip')->post($this->url('/ik/organizasyon/liste/pozisyonlar'), ['name' => 'Yazılım Müdürü'])->assertSessionHasErrors('name');
        $this->as('sahip')->post($this->url('/ik/organizasyon/liste/unvanlar'), ['name' => 'Yazılım Müdürü'])->assertRedirect();

        $this->as('sahip')->get($this->url('/ik/organizasyon/liste/pozisyonlar'))->assertOk()->assertSee('Yazılım Müdürü');
        $this->as('sahip')->get($this->url('/ik/organizasyon/liste/bilinmeyen'))->assertNotFound();
    }

    public function test_pozisyon_guncellenir_pasif_yapilir_silinir(): void
    {
        $this->inA();
        $p = HrmPosition::create(['name' => 'Uzman']);

        $this->as('sahip')->put($this->url('/ik/organizasyon/liste/pozisyonlar/'.$p->id), ['name' => 'Uzman Yardımcısı'])->assertRedirect();
        $this->as('sahip')->put($this->url('/ik/organizasyon/liste/pozisyonlar/'.$p->id.'/durum'))->assertRedirect();
        $this->inA();
        $this->assertSame('Uzman Yardımcısı', $p->fresh()->name);
        $this->assertFalse($p->fresh()->is_active);

        $this->as('sahip')->delete($this->url('/ik/organizasyon/liste/pozisyonlar/'.$p->id))->assertRedirect();
        $this->inA();
        $this->assertSame(0, HrmPosition::count());
    }

    public function test_sube_ozelligi_kapaliysa_subeler_404(): void
    {
        $this->as('sahip')->put($this->url('/ik/ayarlar'), ['modules' => ['personel', 'organizasyon'], 'features' => ['organizasyon.sema'], 'personnel_number_mode' => 'auto'])->assertRedirect();

        $this->as('sahip')->get($this->url('/ik/organizasyon/liste/subeler'))->assertNotFound();
        $this->as('sahip')->get($this->url('/ik/organizasyon/sema'))->assertOk();
        $this->as('sahip')->get($this->url('/ik/organizasyon/gecmis'))->assertNotFound();   // geçmiş özelliği de kapalı
        $this->as('sahip')->get($this->url('/ik/organizasyon/liste/pozisyonlar'))->assertOk();
    }

    public function test_modul_kapaliysa_organizasyon_acilmaz(): void
    {
        $this->as('sahip')->put($this->url('/ik/ayarlar'), ['modules' => ['personel'], 'personnel_number_mode' => 'auto'])->assertRedirect();

        $this->as('sahip')->get($this->url('/ik/organizasyon'))->assertNotFound();
        $this->as('sahip')->post($this->url('/ik/organizasyon/departmanlar'), ['name' => 'X'])->assertNotFound();
    }

    public function test_degisiklik_gecmisi_onceki_ve_yeni_degeri_gosterir(): void
    {
        $this->as('sahip')->post($this->url('/ik/organizasyon/departmanlar'), ['name' => 'Satış'])->assertRedirect();
        $this->inA();
        $id = HrmDepartment::where('name', 'Satış')->value('id');
        $this->as('sahip')->put($this->url('/ik/organizasyon/departmanlar/'.$id), ['name' => 'Satış ve Pazarlama', 'is_active' => 1])->assertRedirect();

        $this->assertDatabaseHas('audit_logs', ['organization_id' => $this->a->id, 'action' => 'hrm.org_changed', 'actor_id' => $this->u['sahip']->id]);

        $this->as('sahip')->get($this->url('/ik/organizasyon/gecmis'))->assertOk()
            ->assertSee('Satış ve Pazarlama')
            ->assertSee('Önceki')
            ->assertSee('Yeni');
    }

    public function test_yetkisiz_kullanici_organizasyonu_goremez(): void
    {
        // Personel rolünün organizasyon.view yetkisi yok
        $this->as('personel')->get($this->url('/ik/organizasyon'))->assertForbidden();
        $this->as('personel')->post($this->url('/ik/organizasyon/departmanlar'), ['name' => 'Hile'])->assertForbidden();
    }

    public function test_ik_personeli_ekler_duzenler_ama_silemez(): void
    {
        $this->giveIkPersoneli();
        $this->inA();
        $d = HrmDepartment::create(['name' => 'Satış']);

        $this->as('ikpers')->get($this->url('/ik/organizasyon'))->assertOk();
        $this->as('ikpers')->post($this->url('/ik/organizasyon/departmanlar'), ['name' => 'Yazılım'])->assertRedirect();
        $this->as('ikpers')->put($this->url('/ik/organizasyon/departmanlar/'.$d->id), ['name' => 'Satış 2', 'is_active' => 1])->assertRedirect();
        $this->as('ikpers')->delete($this->url('/ik/organizasyon/departmanlar/'.$d->id))->assertForbidden();

        $this->inA();
        $this->assertNotNull(HrmDepartment::find($d->id));
    }

    // ── A/B izolasyonu (Modules/README kural 10) ──

    public function test_a_firmasi_b_firmasinin_organizasyonunu_goremez_degistiremez(): void
    {
        // B firması verisi
        app(CurrentOrganization::class)->set($this->b);
        $bDept = HrmDepartment::create(['name' => 'B Gizli Departman']);
        $bPos = HrmPosition::create(['name' => 'B Gizli Pozisyon']);
        $bTitle = HrmJobTitle::create(['name' => 'B Gizli Unvan']);
        $bBranch = HrmBranch::create(['name' => 'B Gizli Şube']);

        // Listede görünmez
        $this->as('sahip')->get($this->url('/ik/organizasyon'))->assertOk()->assertDontSee('B Gizli Departman');
        $this->as('sahip')->get($this->url('/ik/organizasyon/sema'))->assertOk()->assertDontSee('B Gizli Departman');
        $this->as('sahip')->get($this->url('/ik/organizasyon/liste/pozisyonlar'))->assertOk()->assertDontSee('B Gizli Pozisyon');
        $this->as('sahip')->get($this->url('/ik/organizasyon/liste/unvanlar'))->assertOk()->assertDontSee('B Gizli Unvan');
        $this->as('sahip')->get($this->url('/ik/organizasyon/liste/subeler'))->assertOk()->assertDontSee('B Gizli Şube');

        // Açılamaz, düzenlenemez, silinemez
        $this->as('sahip')->get($this->url('/ik/organizasyon/departmanlar/'.$bDept->id.'/duzenle'))->assertNotFound();
        $this->as('sahip')->put($this->url('/ik/organizasyon/departmanlar/'.$bDept->id), ['name' => 'Ele geçti', 'is_active' => 1])->assertNotFound();
        $this->as('sahip')->put($this->url('/ik/organizasyon/departmanlar/'.$bDept->id.'/durum'))->assertNotFound();
        $this->as('sahip')->delete($this->url('/ik/organizasyon/departmanlar/'.$bDept->id))->assertNotFound();

        foreach ([['pozisyonlar', $bPos], ['unvanlar', $bTitle], ['subeler', $bBranch]] as [$type, $item]) {
            $this->as('sahip')->put($this->url("/ik/organizasyon/liste/{$type}/".$item->id), ['name' => 'Ele geçti'])->assertNotFound();
            $this->as('sahip')->put($this->url("/ik/organizasyon/liste/{$type}/".$item->id.'/durum'))->assertNotFound();
            $this->as('sahip')->delete($this->url("/ik/organizasyon/liste/{$type}/".$item->id))->assertNotFound();
        }

        // B'nin departmanı A'da üst departman olarak seçilemez
        $this->as('sahip')->post($this->url('/ik/organizasyon/departmanlar'), ['name' => 'Sızıntı', 'parent_id' => $bDept->id])->assertSessionHasErrors('parent_id');

        // Hiçbiri değişmedi
        app(CurrentOrganization::class)->set($this->b);
        $this->assertSame('B Gizli Departman', $bDept->fresh()->name);
        $this->assertTrue($bDept->fresh()->is_active);
        $this->assertNotNull(HrmPosition::find($bPos->id));
        $this->assertNotNull(HrmJobTitle::find($bTitle->id));
        $this->assertNotNull(HrmBranch::find($bBranch->id));
        $this->assertSame(0, HrmDepartment::where('name', 'Sızıntı')->count());
    }

    public function test_gecmiste_baska_firmanin_kayitlari_gorunmez(): void
    {
        $this->as('bsahip')->post($this->url('/ik/organizasyon/departmanlar', 'firmab'), ['name' => 'B Gizli Departman'])->assertRedirect();
        $this->as('sahip')->post($this->url('/ik/organizasyon/departmanlar'), ['name' => 'A Departmanı'])->assertRedirect();

        $this->as('sahip')->get($this->url('/ik/organizasyon/gecmis'))->assertOk()
            ->assertSee('A Departmanı')
            ->assertDontSee('B Gizli Departman');
    }

    public function test_ayni_ad_iki_firmada_serbest(): void
    {
        $this->as('sahip')->post($this->url('/ik/organizasyon/liste/pozisyonlar'), ['name' => 'Müdür'])->assertRedirect();
        $this->as('bsahip')->post($this->url('/ik/organizasyon/liste/pozisyonlar', 'firmab'), ['name' => 'Müdür'])->assertRedirect();

        $this->assertSame(2, HrmPosition::withoutGlobalScopes()->where('name', 'Müdür')->count());
    }
}
