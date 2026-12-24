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
use Modules\Hrm\Models\HrmRole;
use Modules\Hrm\Models\HrmRoleAssignment;
use Modules\Hrm\Models\HrmSetting;
use Modules\Hrm\Support\Catalog;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmRoles;
use Modules\Hrm\Support\HrmSettings;
use Tests\TestCase;

/** İK temeli: modül aç/kapat, roller, yetkiler ve A/B firma izolasyonu. */
class FoundationTest extends TestCase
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

        // key => [firma, firma rolü, ürün rolü]
        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'mudur' => [$this->a, 'member', 'manager'],
            'personel' => [$this->a, 'member', 'staff'],
            'bsahip' => [$this->b, 'owner', 'manager'],
            'bpersonel' => [$this->b, 'member', 'staff'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();   // fresh: veritabanı varsayılanı (status=active) modele gelsin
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

    /** Firma bağlamında (HTTP dışında) bir kullanıcının İK yetkilerini hesaplar. */
    private function accessOf(string $key): HrmAccess
    {
        $org = $key === 'bsahip' || $key === 'bpersonel' ? $this->b : $this->a;
        $current = app(CurrentOrganization::class);
        $current->set($org);
        $current->setMembership($this->m[$key]);

        app(HrmSettings::class)->forget();
        app(HrmAccess::class)->forget();
        HrmRoles::ensureDefaults();

        return app(HrmAccess::class);
    }

    private function enable(Organization $org, array $modules): void
    {
        app(CurrentOrganization::class)->set($org);
        HrmSetting::updateOrCreate(['organization_id' => $org->id], ['modules' => array_fill_keys($modules, true)]);
        app(HrmSettings::class)->forget();
    }

    // ── Modül aç/kapat ──

    public function test_yeni_firmada_yalnizca_varsayilan_moduller_acik(): void
    {
        $this->as('sahip')->get($this->url('/ik'))->assertOk()
            ->assertSee('Personel Yönetimi')
            ->assertSee('Organizasyon Yönetimi')
            ->assertDontSee('İzin ve Devamsızlık')
            ->assertDontSee('Ücret ve Yan Haklar');
    }

    public function test_kapali_modul_acilmaz_acik_modul_acilir(): void
    {
        $this->as('sahip')->get($this->url('/ik/modul/izin'))->assertNotFound();
        // Hazır modül kendi sayfasına yönlenir
        $this->as('sahip')->get($this->url('/ik/modul/personel'))->assertRedirect();
        $this->as('sahip')->get($this->url('/ik/modul/olmayan'))->assertNotFound();
    }

    public function test_ayarlari_yalnizca_yetkili_gorur(): void
    {
        $this->as('personel')->get($this->url('/ik/ayarlar'))->assertForbidden();
        $this->as('mudur')->get($this->url('/ik/ayarlar'))->assertForbidden();   // İK yöneticisi ayar yönetemez
        $this->as('sahip')->get($this->url('/ik/ayarlar'))->assertOk();
    }

    public function test_modul_acilir_ve_islem_kaydi_tutulur(): void
    {
        $this->as('sahip')->put($this->url('/ik/ayarlar'), [
            'modules' => ['personel', 'organizasyon', 'izin'],
            'features' => ['izin.takvim'],
            'personnel_number_mode' => 'manual',
        ])->assertRedirect();

        $this->as('sahip')->get($this->url('/ik/modul/izin'))->assertRedirect();   // hazır modül kendi sayfasına yönlenir

        app(CurrentOrganization::class)->set($this->a);
        $row = HrmSetting::first();
        $this->assertTrue($row->modules['izin']);
        $this->assertFalse($row->modules['ucret']);
        $this->assertTrue($row->features['izin.takvim']);
        $this->assertFalse($row->features['izin.saatlik']);
        $this->assertSame('manual', $row->personnel_number_mode);

        $this->assertDatabaseHas('audit_logs', ['organization_id' => $this->a->id, 'action' => 'hrm.settings_updated', 'actor_id' => $this->u['sahip']->id]);
    }

    public function test_bagimliligi_acik_olmayan_modul_acilamaz(): void
    {
        $this->as('sahip')->put($this->url('/ik/ayarlar'), [
            'modules' => ['izin'],     // personel kapalı olamaz: izin ona bağlı
            'personnel_number_mode' => 'auto',
        ])->assertSessionHasErrors('modules');

        app(CurrentOrganization::class)->set($this->a);
        $this->assertNull(HrmSetting::first()?->modules['izin'] ?? null);
    }

    public function test_modul_kapatinca_yetkisi_gecersiz_olur_kayit_silinmez(): void
    {
        $this->enable($this->a, ['personel', 'organizasyon', 'izin']);
        $this->assertTrue($this->accessOf('sahip')->can('izin.view'));

        $this->as('sahip')->put($this->url('/ik/ayarlar'), ['modules' => ['personel'], 'personnel_number_mode' => 'auto'])->assertRedirect();

        $this->assertFalse($this->accessOf('sahip')->can('izin.view'));
        $this->assertFalse($this->accessOf('sahip')->can('organizasyon.view'));
        $this->assertTrue($this->accessOf('sahip')->can('personel.view'));
        $this->assertSame(5, HrmRole::count());   // roller ve diğer kayıtlar yerinde
    }

    public function test_ozellik_kapaliysa_modul_acik_olsa_da_ozellik_kapali(): void
    {
        $this->enable($this->a, ['personel', 'izin']);
        $row = HrmSetting::first();
        $row->update(['features' => ['izin.saatlik' => false]]);
        app(HrmSettings::class)->forget();

        $settings = app(HrmSettings::class);
        $this->assertFalse($settings->featureEnabled('izin', 'saatlik'));
        $this->assertTrue($settings->featureEnabled('izin', 'takvim'));
        $this->assertFalse($settings->featureEnabled('ucret', 'yan_haklar'));   // modül kapalı
    }

    // ── Yetki çözümleme ──

    public function test_hazir_roller_ilk_kullanimda_olusur(): void
    {
        $this->as('sahip')->get($this->url('/ik'))->assertOk();

        app(CurrentOrganization::class)->set($this->a);
        $this->assertSame(5, HrmRole::count());
        $this->assertSame(['yonetici', 'ik_yoneticisi', 'ik_personeli', 'departman_yoneticisi', 'personel'], HrmRole::orderBy('id')->pluck('system_key')->all());

        // Firma B'ye hiçbir şey oluşmadı
        app(CurrentOrganization::class)->set($this->b);
        $this->assertSame(0, HrmRole::count());
    }

    public function test_firma_sahibi_her_zaman_yonetici(): void
    {
        $this->enable($this->a, ['personel']);
        $access = $this->accessOf('sahip');

        $this->assertTrue($access->isAdmin());
        $this->assertTrue($access->can('ayarlar.manage'));
        $this->assertTrue($access->can('alan.ucret'));
        $this->assertSame('all', $access->scope());
    }

    public function test_rol_atanmamis_kullanici_urun_rolune_gore_varsayilan_alir(): void
    {
        $this->enable($this->a, ['personel', 'izin']);

        $mudur = $this->accessOf('mudur');   // ürün rolü manager → İK yöneticisi
        $this->assertTrue($mudur->can('personel.view'));
        $this->assertTrue($mudur->can('izin.approve'));
        $this->assertFalse($mudur->can('ayarlar.manage'));
        $this->assertSame('all', $mudur->scope());

        $personel = $this->accessOf('personel');   // ürün rolü staff → Personel
        $this->assertFalse($personel->can('personel.view'));
        $this->assertTrue($personel->can('izin.create'));
        $this->assertFalse($personel->can('izin.approve'));
        $this->assertSame('self', $personel->scope());
    }

    public function test_birden_fazla_rolun_yetkileri_birlesir_en_genis_kapsam_gecerli(): void
    {
        $this->enable($this->a, ['personel', 'izin']);
        $this->accessOf('personel');   // hazır rolleri oluşturur

        foreach (['departman_yoneticisi', 'personel'] as $key) {
            HrmRoleAssignment::create(['membership_id' => $this->m['personel']->id, 'hrm_role_id' => HrmRole::where('system_key', $key)->value('id')]);
        }

        $access = $this->accessOf('personel');
        $this->assertTrue($access->can('izin.approve'));   // departman yöneticisinden
        $this->assertTrue($access->can('izin.create'));    // personelden
        $this->assertSame('department', $access->scope());
    }

    public function test_kapali_uyelik_hicbir_yetki_almaz(): void
    {
        $this->m['personel']->update(['status' => Membership::STATUS_DISABLED]);

        $access = $this->accessOf('personel');
        $this->assertFalse($access->can('izin.create'));
        $this->assertSame([], $access->permissions());
    }

    // ── Roller ──

    public function test_rol_olusturulur_duzenlenir_atanir_silinir(): void
    {
        $this->as('sahip')->post($this->url('/ik/roller'), [
            'name' => 'Bordro uzmanı', 'scope' => 'all', 'permissions' => ['personel.view', 'ucret.view', 'alan.ucret'],
        ])->assertRedirect();

        app(CurrentOrganization::class)->set($this->a);
        $role = HrmRole::where('name', 'Bordro uzmanı')->firstOrFail();
        $this->assertSame(['personel.view', 'ucret.view', 'alan.ucret'], $role->permissions);

        $this->as('sahip')->put($this->url('/ik/roller/'.$role->id), [
            'name' => 'Bordro uzmanı', 'scope' => 'department', 'permissions' => ['personel.view'],
        ])->assertRedirect();
        $this->assertSame('department', $role->fresh()->scope);

        $this->as('sahip')->put($this->url('/ik/roller/atama/'.$this->m['personel']->id), ['roles' => [$role->id]])->assertRedirect();
        $this->assertSame(1, HrmRoleAssignment::where('membership_id', $this->m['personel']->id)->count());

        $this->as('sahip')->delete($this->url('/ik/roller/'.$role->id))->assertRedirect();
        $this->assertNull(HrmRole::find($role->id));
        $this->assertSame(0, HrmRoleAssignment::count());   // atamalar da gider

        foreach (['hrm.role_created', 'hrm.role_updated', 'hrm.roles_assigned', 'hrm.role_deleted'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['organization_id' => $this->a->id, 'action' => $action]);
        }
    }

    public function test_hazir_roller_silinemez_yonetici_rolu_degistirilemez(): void
    {
        $this->as('sahip')->get($this->url('/ik'))->assertOk();
        app(CurrentOrganization::class)->set($this->a);

        $admin = HrmRole::where('system_key', 'yonetici')->firstOrFail();
        $personel = HrmRole::where('system_key', 'personel')->firstOrFail();

        $this->as('sahip')->delete($this->url('/ik/roller/'.$personel->id))->assertForbidden();
        $this->as('sahip')->put($this->url('/ik/roller/'.$admin->id), ['name' => 'x', 'scope' => 'self', 'permissions' => []])->assertForbidden();
        $this->as('sahip')->get($this->url('/ik/roller/'.$admin->id.'/duzenle'))->assertForbidden();
    }

    public function test_rol_yonetimi_yetkisiz_kullaniciya_kapali(): void
    {
        $this->as('personel')->get($this->url('/ik/roller'))->assertForbidden();
        $this->as('mudur')->get($this->url('/ik/roller'))->assertForbidden();
        $this->as('personel')->post($this->url('/ik/roller'), ['name' => 'Hile', 'scope' => 'all', 'permissions' => ['ucret.view']])->assertForbidden();
    }

    public function test_yetki_yukseltme_engellenir(): void
    {
        $this->as('sahip')->get($this->url('/ik'));   // hazır roller
        app(CurrentOrganization::class)->set($this->a);

        // Yetkili olmayan "mudur"a yalnızca rol yönetimi + personel görüntüleme veren özel rol
        $mini = HrmRole::create(['name' => 'Rol yöneticisi', 'scope' => 'all', 'permissions' => ['roller.manage', 'personel.view']]);
        HrmRoleAssignment::create(['membership_id' => $this->m['personel']->id, 'hrm_role_id' => $mini->id]);

        // Sahip olmadığı yetkiyi (ucret.view) bir role ekleyemez
        $this->as('personel')->post($this->url('/ik/roller'), ['name' => 'Sinsi', 'scope' => 'all', 'permissions' => ['ucret.view']])
            ->assertSessionHasErrors('permissions');
        $this->assertNull(HrmRole::where('name', 'Sinsi')->first());

        // Sahip olduğu yetkilerle rol oluşturabilir
        $this->as('personel')->post($this->url('/ik/roller'), ['name' => 'Güvenli', 'scope' => 'self', 'permissions' => ['personel.view']])->assertRedirect();
        $this->assertNotNull(HrmRole::where('name', 'Güvenli')->first());

        // İşletme yöneticisi rolünü ya da ücret yetkili bir rolü başkasına atayamaz
        $hazirYonetici = HrmRole::where('system_key', 'yonetici')->value('id');
        $this->as('personel')->put($this->url('/ik/roller/atama/'.$this->m['mudur']->id), ['roles' => [$hazirYonetici]])
            ->assertSessionHasErrors('roles');
        $this->assertSame(0, HrmRoleAssignment::where('membership_id', $this->m['mudur']->id)->count());
    }

    public function test_kimse_kendi_rollerini_degistiremez(): void
    {
        $this->as('sahip')->get($this->url('/ik'));
        app(CurrentOrganization::class)->set($this->a);

        $mini = HrmRole::create(['name' => 'Rol yöneticisi', 'scope' => 'all', 'permissions' => ['roller.manage']]);
        HrmRoleAssignment::create(['membership_id' => $this->m['personel']->id, 'hrm_role_id' => $mini->id]);

        $this->as('personel')->put($this->url('/ik/roller/atama/'.$this->m['personel']->id), ['roles' => []])->assertForbidden();
    }

    // ── A/B izolasyonu ──

    public function test_baska_firmanin_rolu_ve_ayari_gorulemez_degistirilemez(): void
    {
        $this->as('bsahip')->get($this->url('/ik', 'firmab'))->assertOk();   // B'nin hazır rolleri oluşur
        app(CurrentOrganization::class)->clear();
        $bRole = HrmRole::withoutGlobalScopes()->where('organization_id', $this->b->id)->where('system_key', 'personel')->firstOrFail();

        // A'nın sahibi B'nin rolünü açamaz, değiştiremez, silemez
        $this->as('sahip')->get($this->url('/ik/roller/'.$bRole->id.'/duzenle'))->assertNotFound();
        $this->as('sahip')->put($this->url('/ik/roller/'.$bRole->id), ['name' => 'Personel', 'scope' => 'all', 'permissions' => ['ucret.view']])->assertNotFound();
        $this->as('sahip')->delete($this->url('/ik/roller/'.$bRole->id))->assertNotFound();
        $this->assertSame(['self_servis.view', 'self_servis.update', 'izin.view', 'izin.create', 'devam.view', 'devam.create', 'performans.view', 'performans.create', 'egitim.view', 'bildirim.view'], $bRole->fresh()->permissions);

        // A'nın sahibi B'nin kullanıcısına rol atayamaz
        $this->as('sahip')->get($this->url('/ik'));
        app(CurrentOrganization::class)->clear();
        $aRole = HrmRole::withoutGlobalScopes()->where('organization_id', $this->a->id)->where('system_key', 'personel')->firstOrFail();
        $this->as('sahip')->put($this->url('/ik/roller/atama/'.$this->m['bpersonel']->id), ['roles' => [$aRole->id]])->assertNotFound();
        $this->assertSame(0, HrmRoleAssignment::withoutGlobalScopes()->where('membership_id', $this->m['bpersonel']->id)->count());

        // B'nin ayarları A'nın ayarlarından bağımsız
        $this->as('sahip')->put($this->url('/ik/ayarlar'), ['modules' => ['personel', 'ucret'], 'personnel_number_mode' => 'auto'])->assertRedirect();
        $this->assertSame(2, HrmSetting::withoutGlobalScopes()->count());
        $b = HrmSetting::withoutGlobalScopes()->where('organization_id', $this->b->id)->first();
        $this->assertFalse($b->modules['ucret'] ?? false);
    }

    public function test_baska_firmanin_rolu_ile_atama_yapilamaz(): void
    {
        $this->as('bsahip')->get($this->url('/ik', 'firmab'));
        app(CurrentOrganization::class)->clear();
        $bRole = HrmRole::withoutGlobalScopes()->where('organization_id', $this->b->id)->where('system_key', 'ik_yoneticisi')->firstOrFail();

        // A'nın kullanıcısına B'nin rolü kimliğiyle atama: doğrulama reddeder
        $this->as('sahip')->put($this->url('/ik/roller/atama/'.$this->m['personel']->id), ['roles' => [$bRole->id]])
            ->assertSessionHasErrors('roles.0');
        $this->assertSame(0, HrmRoleAssignment::withoutGlobalScopes()->where('membership_id', $this->m['personel']->id)->count());
    }
}
