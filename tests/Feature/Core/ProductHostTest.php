<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Hrm\Models\HrmSetting;
use Tests\TestCase;

/** Ürün adresleri: hrm.<domain> şirketin kendi firmasının İK ürününe doğrudan açılır; diğer firmalar etkilenmez. */
class ProductHostTest extends TestCase
{
    use RefreshDatabase;

    private Organization $own;
    private Organization $other;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['platform.own_organization' => 'kendimiz']);

        $this->own = Organization::create(['name' => 'Kendimiz AŞ', 'subdomain' => 'kendimiz', 'user_capacity' => 10]);
        $this->other = Organization::create(['name' => 'Müşteri Ltd', 'subdomain' => 'musteri', 'user_capacity' => 10]);

        foreach ([$this->own, $this->other] as $org) {
            app(CurrentOrganization::class)->clear();
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'hrm', 'starts_at' => now()->subDay()->toDateString()]);
            app(CurrentOrganization::class)->set($org);
            HrmSetting::create(['modules' => ['personel' => true], 'features' => []]);
        }
        app(CurrentOrganization::class)->clear();

        foreach (['sahip' => $this->own, 'erisimsiz' => $this->own, 'musteri' => $this->other] as $key => $org) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $key === 'erisimsiz' ? 'member' : 'owner'])->fresh();
            if ($key !== 'erisimsiz') {
                ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => 'manager']);
            }
        }
    }

    private function url(string $sub, string $path = '/'): string
    {
        return 'http://'.$sub.'.'.config('platform.domain').$path;
    }

    private function as(string $key)
    {
        return $this->actingAs($this->u[$key], 'web')->withSession([LoginController::SESSION_KEY => $this->m[$key]->organization_id]);
    }

    public function test_urun_adresi_kendi_firmamizin_giris_sayfasini_acar(): void
    {
        $this->get($this->url('hrm', '/giris'))->assertOk()->assertSee('Kendimiz AŞ')->assertSee('HRM')->assertDontSee('Müşteri Ltd');
    }

    public function test_urun_adresinde_erisimi_olan_dogrudan_urune_girer(): void
    {
        $this->as('sahip')->get($this->url('hrm'))->assertRedirect($this->url('hrm', '/ik'));
    }

    public function test_urun_sayfasi_urun_adresinde_acilir_ve_baglantilar_adreste_kalir(): void
    {
        $this->as('sahip')->get($this->url('hrm', '/ik'))->assertOk()->assertSee('//hrm.'.config('platform.domain'), false);
    }

    public function test_urun_adresinde_giris_yapinca_urune_gidilir(): void
    {
        User::whereKey($this->u['sahip']->id)->update(['password' => bcrypt('Gizli-123')]);

        $this->post($this->url('hrm', '/giris'), ['email' => 'sahip@test.com', 'password' => 'Gizli-123'])
            ->assertRedirect(rtrim($this->url('hrm'), '/'));
    }

    public function test_urune_erisimi_olmayan_urun_ana_sayfasini_gorur_yonlendirilmez(): void
    {
        $this->as('erisimsiz')->get($this->url('hrm'))->assertOk()->assertSee('Bu ürüne erişiminiz yok');
    }

    public function test_urun_adresi_baska_urunu_olmayan_firmada_ana_sayfaya_duser(): void
    {
        // crm adresi: firmanın crm aboneliği yok → yönlendirme yok, normal ana sayfa
        $this->as('sahip')->get($this->url('crm'))->assertOk();
    }

    public function test_urun_adresinde_abonelik_ve_odeme_menusu_gizlenir_firma_adresinde_gorunur(): void
    {
        $this->as('sahip')->get($this->url('hrm', '/ik'))->assertOk()->assertDontSee('Abonelik')->assertDontSee('Ödeme');
        $this->as('sahip')->get($this->url('kendimiz', '/kullanicilar'))->assertOk()->assertSee('Abonelik')->assertSee('Ödeme');
    }

    public function test_normal_firma_adresi_etkilenmez(): void
    {
        $this->as('musteri')->get($this->url('musteri'))->assertOk()->assertSee('Müşteri Ltd');
        $this->as('sahip')->get($this->url('kendimiz'))->assertOk();   // kendi firma adresimiz de eskisi gibi çalışır
    }

    public function test_baska_firmanin_kullanicisi_urun_adresinden_icerik_goremez(): void
    {
        $r = $this->as('musteri')->get($this->url('hrm', '/ik'));
        $this->assertNotSame(200, $r->getStatusCode());
    }

    public function test_sahip_firma_tanimli_degilse_urun_adresi_404_verir(): void
    {
        config(['platform.own_organization' => 'yokboyle']);

        $this->get($this->url('hrm', '/giris'))->assertNotFound();
    }

    public function test_tanimsiz_adres_404_verir_urun_adresleri_listeyle_sinirlidir(): void
    {
        $this->get($this->url('hr', '/giris'))->assertNotFound();
        $this->get($this->url('x.hrm', '/giris'))->assertNotFound();
    }

    // ── hrm.<domain> yeni düzen: sol menü, başlık bandı, kullanıcı yönetimi ──

    public function test_urun_adresinde_sol_menu_yonetim_grubu_ve_baslik_bandi_gorunur(): void
    {
        $r = $this->as('sahip')->get($this->url('hrm', '/ik'))->assertOk();
        $r->assertSee('class="shell"', false)->assertSee('shell-band', false)->assertSee('gsearchInput', false)->assertSee('Webtymize HRM');
        $r->assertSee('Yönetim')->assertSee('Kullanıcılar')->assertSee('İşlem Kayıtları')->assertSee('Ayarlar');
        $r->assertSee('class="shell-user"', false)->assertSee('js/hrm-datepicker.js', false)->assertSee('webtymize-digital-yatay.png', false);
        $r->assertDontSee('İşe Başlama ve İşten Ayrılma')->assertDontSee('Personel Yönetimi');
        // Firma adresinde eski üst menü sürer
        $this->as('sahip')->get($this->url('kendimiz', '/kullanicilar'))->assertOk()->assertDontSee('class="shell"', false);
    }

    public function test_urun_adresinde_kullanicilar_sayfasinda_yetki_sutunu_var_kapasite_yok(): void
    {
        $r = $this->as('sahip')->get($this->url('hrm', '/kullanicilar'))->assertOk();
        $r->assertSee('<th>Rol</th>', false)->assertSee('İşlemler')->assertSee('Kullanıcı Ekle')->assertDontSee('Ürün erişimi')->assertDontSee('Kapasite');
        // Tek rol düzeni: ayrı "Yetki" sütunu ve Sahip/Yönetici/Üye seçenekleri yok; yalnızca Yönetici ve Kullanıcı
        $r->assertDontSee('<th>Yetki</th>', false)->assertDontSee('>Üye<', false)->assertDontSee('>Görüntüleyici<', false);
        $this->assertSame(1, substr_count($r->getContent(), '<th>Rol</th>'));
    }

    public function test_urun_adresinde_kullanici_eklenir_sifre_bir_kez_gosterilir_ve_kapasite_sinirsizdir(): void
    {
        $this->own->update(['user_capacity' => 1]);

        $this->as('sahip')->post($this->url('hrm', '/kullanicilar'), ['name' => 'Yeni Kişi', 'email' => 'yeni@test.com', 'role' => 'member', 'access' => 'staff'])
            ->assertRedirect()->assertSessionHas('new_password');

        $user = User::where('email', 'yeni@test.com')->firstOrFail();
        $mem = Membership::withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame($this->own->id, $mem->organization_id);
        $this->assertTrue(ProductAccess::withoutGlobalScopes()->where('membership_id', $mem->id)->where('product_key', 'hrm')->where('role', 'staff')->exists());
    }

    public function test_kullanici_ekleme_firma_adresinde_404_verir(): void
    {
        $this->as('sahip')->post($this->url('kendimiz', '/kullanicilar'), ['name' => 'X Kişi', 'email' => 'x@test.com', 'role' => 'member'])->assertNotFound();
    }

    public function test_urun_adresinde_sifre_belirlenir_ve_giris_yapilabilir(): void
    {
        $this->as('sahip')->post($this->url('hrm', '/kullanicilar'), ['name' => 'Yeni Kişi', 'email' => 'yeni@test.com', 'role' => 'member', 'access' => 'staff']);
        $mem = Membership::withoutGlobalScopes()->whereHas('user', fn ($q) => $q->where('email', 'yeni@test.com'))->firstOrFail();

        $this->as('sahip')->put($this->url('hrm', '/kullanicilar/'.$mem->id.'/sifre'), ['password' => 'BuYeniSifre2026'])
            ->assertRedirect()->assertSessionHas('new_password');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('BuYeniSifre2026', $mem->user->fresh()->password));
    }

    public function test_baska_firmada_da_uyesi_olan_kullanicinin_sifresi_belirlenmez(): void
    {
        $this->as('sahip')->post($this->url('hrm', '/kullanicilar'), ['name' => 'Ortak Kişi', 'email' => 'ortak@test.com', 'role' => 'member', 'access' => 'staff']);
        $user = User::where('email', 'ortak@test.com')->firstOrFail();
        $mem = Membership::withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
        app(CurrentOrganization::class)->clear();   // istek sonrası kalan firma bağlamı başka firmaya yazmayı engeller
        Membership::create(['organization_id' => $this->other->id, 'user_id' => $user->id, 'role' => 'member']);

        $old = $user->password;
        $this->as('sahip')->put($this->url('hrm', '/kullanicilar/'.$mem->id.'/sifre'), ['password' => 'BuYeniSifre2026'])->assertRedirect();
        $this->assertSame($old, $user->fresh()->password);
    }

    public function test_urun_adresinde_kullanici_silinir_son_sahip_ve_kendisi_silinemez(): void
    {
        $this->as('sahip')->post($this->url('hrm', '/kullanicilar'), ['name' => 'Silinecek', 'email' => 'sil@test.com', 'role' => 'member', 'access' => 'staff']);
        $user = User::where('email', 'sil@test.com')->firstOrFail();
        $mem = Membership::withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();

        $this->as('sahip')->delete($this->url('hrm', '/kullanicilar/'.$mem->id))->assertRedirect();
        $this->assertNull(User::where('email', 'sil@test.com')->first());
        $this->assertFalse(Membership::withoutGlobalScopes()->where('id', $mem->id)->exists());

        // tek sahip kendini silemez
        $this->as('sahip')->delete($this->url('hrm', '/kullanicilar/'.$this->m['sahip']->id))->assertForbidden();
        $this->assertTrue(Membership::withoutGlobalScopes()->where('id', $this->m['sahip']->id)->exists());
    }

    public function test_urun_adresindeki_davet_postasi_hrm_adresini_ve_urun_adini_kullanir(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->as('sahip')->post($this->url('hrm', '/kullanicilar/davet'), ['email' => 'davetli@test.com', 'role' => 'member'])->assertRedirect();

        \Illuminate\Support\Facades\Mail::assertSent(\App\Core\Memberships\Mail\InvitationMail::class, function ($mail) {
            return $mail->hasTo('davetli@test.com')
                && str_contains($mail->envelope()->subject, "Webtymize HRM'e")
                && str_contains($mail->render(), 'hrm.'.config('platform.domain').'/davet/');
        });
    }

    public function test_kullanicilar_sayfasi_son_giris_zamanini_gosterir(): void
    {
        $this->as('sahip')->get($this->url('hrm', '/kullanicilar'))->assertOk()->assertSee('Son giriş')->assertSee('Henüz girmedi');
    }

    public function test_urun_adresinde_sekme_basligi_modul_adi_ve_uygulama_adidir_ve_ayarlarda_logo_alani_yoktur(): void
    {
        $this->as('sahip')->get($this->url('hrm', '/ik/personel'))->assertOk()->assertSee('<title>Personel | Webtymize HRM</title>', false);
        $this->as('sahip')->get($this->url('hrm', '/ik'))->assertOk()->assertSee('<title>Ana Sayfa | Webtymize HRM</title>', false);

        $this->as('sahip')->get($this->url('hrm', '/ayarlar'))->assertOk()->assertDontSee('Üst Çubuk Görünümü')->assertDontSee('<h2>Logo</h2>', false)->assertSee('Tema');
        $this->as('sahip')->get($this->url('kendimiz', '/ayarlar'))->assertOk()->assertSee('Üst Çubuk Görünümü')->assertSee('<h2>Logo</h2>', false);
    }
}
