<?php

namespace Tests\Feature\Crm;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\Contact;
use Modules\Crm\Models\CrmOption;
use Tests\TestCase;

/** CRM çekirdeği: şirket, kişi, ayarlar, yetki kapsamı ve A/B firma izolasyonu. */
class CrmCoreTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 20]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 20]);

        foreach ([$this->a, $this->b] as $org) {
            app(CurrentOrganization::class)->clear();
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'crm', 'starts_at' => now()->subDay()->toDateString()]);
        }
        app(CurrentOrganization::class)->clear();

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'uye' => [$this->a, 'member', 'staff'],
            'uye2' => [$this->a, 'member', 'staff'],
            'gorur' => [$this->a, 'member', 'viewer'],
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'crm', 'role' => $productRole]);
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

    private function inOrg(Organization $org): void
    {
        app(CurrentOrganization::class)->clear();
        app(CurrentOrganization::class)->set($org);
    }

    private function company(string $name, string $ownerKey = 'sahip', ?Organization $org = null): Company
    {
        $this->inOrg($org ?? $this->a);

        return Company::create(['name' => $name, 'owner_membership_id' => $this->m[$ownerKey]->id, 'created_by_membership_id' => $this->m[$ownerKey]->id]);
    }

    public function test_ana_sayfa_ve_menu_acilir(): void
    {
        $this->as('sahip')->get($this->url('/crm'))->assertOk()->assertSee('Şirketler')->assertSee('Kişiler');
        $this->as('sahip')->get($this->url('/crm/hakkinda'))->assertOk()->assertSee('Webtymize CRM');
    }

    public function test_sirket_olusturma_ve_listeleme(): void
    {
        $this->as('uye')->post($this->url('/crm/sirketler'), ['name' => 'Acme Ltd', 'city' => 'İzmir', 'labels' => 'vip, yeni'])->assertRedirect();

        $this->inOrg($this->a);
        $c = Company::where('name', 'Acme Ltd')->firstOrFail();
        $this->assertSame($this->m['uye']->id, $c->owner_membership_id);
        $this->assertSame(['vip', 'yeni'], $c->labels);

        $this->as('uye')->get($this->url('/crm/sirketler'))->assertOk()->assertSee('Acme Ltd');
    }

    public function test_gorur_kayit_olusturamaz_ve_duzenleyemez(): void
    {
        $c = $this->company('Ortak Ltd', 'gorur');

        $this->as('gorur')->post($this->url('/crm/sirketler'), ['name' => 'Yeni'])->assertForbidden();
        $this->as('gorur')->put($this->url('/crm/sirketler/'.$c->id), ['name' => 'Degisti'])->assertNotFound();
        $this->as('gorur')->get($this->url('/crm/sirketler/'.$c->id))->assertOk();
    }

    public function test_kullanici_yalnizca_kendi_kayitlarini_gorur_yonetici_hepsini(): void
    {
        $mine = $this->company('Benim Sirketim', 'uye');
        $other = $this->company('Baskasinin Sirketi', 'uye2');

        $this->as('uye')->get($this->url('/crm/sirketler'))->assertOk()->assertSee('Benim Sirketim')->assertDontSee('Baskasinin Sirketi');
        $this->as('uye')->get($this->url('/crm/sirketler/'.$other->id))->assertNotFound();
        $this->as('uye')->put($this->url('/crm/sirketler/'.$other->id), ['name' => 'Ele gecirildi'])->assertNotFound();
        $this->as('uye')->get($this->url('/crm/sirketler/'.$mine->id))->assertOk();

        $this->as('sahip')->get($this->url('/crm/sirketler'))->assertOk()->assertSee('Benim Sirketim')->assertSee('Baskasinin Sirketi');
    }

    public function test_ayni_isimli_sirket_onay_ister(): void
    {
        $this->company('Tekrar Ltd');

        $this->as('sahip')->post($this->url('/crm/sirketler'), ['name' => 'tekrar ltd'])->assertSessionHas('duplicate');
        $this->inOrg($this->a);
        $this->assertSame(1, Company::count());

        $this->as('sahip')->post($this->url('/crm/sirketler'), ['name' => 'tekrar ltd', 'yine_de' => '1'])->assertRedirect();
        $this->inOrg($this->a);
        $this->assertSame(2, Company::count());
    }

    public function test_kisi_bagimsiz_olabilir_sirketli_olabilir(): void
    {
        $c = $this->company('Bagli Ltd');

        $this->as('sahip')->post($this->url('/crm/kisiler'), ['first_name' => 'Ayşe', 'last_name' => 'Kaya', 'company_id' => $c->id])->assertRedirect();
        $this->as('sahip')->post($this->url('/crm/kisiler'), ['first_name' => 'Bağımsız', 'email' => 'b@test.com'])->assertRedirect();

        $this->inOrg($this->a);
        $this->assertSame($c->id, Contact::where('first_name', 'Ayşe')->value('company_id'));
        $this->assertNull(Contact::where('first_name', 'Bağımsız')->value('company_id'));

        $this->as('sahip')->get($this->url('/crm/sirketler/'.$c->id.'?panel=1'))->assertOk()->assertSee('Ayşe Kaya');
    }

    public function test_kisi_gorunmeyen_sirkete_baglanamaz(): void
    {
        $gizli = $this->company('Gizli Ltd', 'uye2');

        $this->as('uye')->post($this->url('/crm/kisiler'), ['first_name' => 'Ali', 'company_id' => $gizli->id])->assertStatus(422);
        $this->inOrg($this->a);
        $this->assertSame(0, Contact::count());
    }

    public function test_sirket_silinince_kisiler_kalir(): void
    {
        $c = $this->company('Silinecek Ltd');
        $this->inOrg($this->a);
        Contact::create(['first_name' => 'Kalan', 'company_id' => $c->id, 'owner_membership_id' => $this->m['sahip']->id]);

        $this->as('uye')->delete($this->url('/crm/sirketler/'.$c->id))->assertForbidden();
        $this->as('sahip')->delete($this->url('/crm/sirketler/'.$c->id))->assertRedirect();

        $this->inOrg($this->a);
        $this->assertSame(0, Company::count());
        $this->assertNull(Contact::where('first_name', 'Kalan')->firstOrFail()->company_id);
    }

    public function test_arsivleme_listeden_kaldirir_ve_geri_alinir(): void
    {
        $c = $this->company('Arsiv Ltd');

        $this->as('sahip')->post($this->url('/crm/sirketler/'.$c->id.'/arsivle'))->assertRedirect();
        $this->as('sahip')->get($this->url('/crm/sirketler'))->assertDontSee('Arsiv Ltd');
        $this->as('sahip')->get($this->url('/crm/sirketler?arsiv=1'))->assertSee('Arsiv Ltd');

        $this->as('sahip')->post($this->url('/crm/sirketler/'.$c->id.'/arsivle'))->assertRedirect();
        $this->as('sahip')->get($this->url('/crm/sirketler'))->assertSee('Arsiv Ltd');
    }

    public function test_ayarlar_yalnizca_yonetici_ve_deger_eklenir(): void
    {
        $this->as('uye')->get($this->url('/crm/ayarlar'))->assertForbidden();
        $this->as('uye')->post($this->url('/crm/ayarlar'), ['type' => 'sector', 'name' => 'Yazılım'])->assertForbidden();

        $this->as('sahip')->post($this->url('/crm/ayarlar'), ['type' => 'sector', 'name' => 'Yazılım'])->assertRedirect();
        $this->as('sahip')->post($this->url('/crm/ayarlar'), ['type' => 'sector', 'name' => 'yazılım'])->assertSessionHasErrors('name');
        $this->as('sahip')->get($this->url('/crm/ayarlar?tur=sector'))->assertOk()->assertSee('Yazılım');
    }

    public function test_baska_firmanin_liste_degeri_kullanilamaz(): void
    {
        $this->inOrg($this->b);
        $foreign = CrmOption::create(['type' => 'sector', 'name' => 'B Sektörü']);

        $this->as('sahip')->post($this->url('/crm/sirketler'), ['name' => 'X Ltd', 'sector_id' => $foreign->id])->assertStatus(422);
    }

    public function test_firma_izolasyonu_a_ve_b(): void
    {
        $ca = $this->company('A Sirketi');
        $cb = $this->company('B Sirketi', 'bsahip', $this->b);
        $this->inOrg($this->b);
        Contact::create(['first_name' => 'BKisi', 'owner_membership_id' => $this->m['bsahip']->id]);

        $this->as('sahip')->get($this->url('/crm/sirketler'))->assertSee('A Sirketi')->assertDontSee('B Sirketi');
        $this->as('sahip')->get($this->url('/crm/kisiler'))->assertDontSee('BKisi');
        $this->as('sahip')->get($this->url('/crm/sirketler/'.$cb->id))->assertNotFound();
        $this->as('sahip')->delete($this->url('/crm/sirketler/'.$cb->id))->assertNotFound();

        $this->as('bsahip')->get($this->url('/crm/sirketler', 'firmab'))->assertSee('B Sirketi')->assertDontSee('A Sirketi');
        $this->as('bsahip')->get($this->url('/crm/sirketler/'.$ca->id, 'firmab'))->assertNotFound();

        // B'nin kullanıcısı A'nın adresine giremez
        $this->as('bsahip')->get($this->url('/crm/sirketler'))->assertRedirect();

        $this->inOrg($this->a);
        $this->assertSame(1, Company::count());
        $this->assertTrue(Company::where('name', 'A Sirketi')->exists());
    }

    public function test_hizli_arama_yalnizca_gorulebilen_kayitlari_doner(): void
    {
        $this->company('Gorunen Ltd', 'uye');
        $this->company('Gorunmeyen Ltd', 'uye2');

        $this->as('uye')->getJson($this->url('/crm/hizli-ara?q=Ltd'))->assertOk()->assertSee('Gorunen Ltd')->assertDontSee('Gorunmeyen Ltd');
    }

    public function test_kullanici_sahip_olmadan_yoneticiyi_atayamaz(): void
    {
        // Kullanıcı sorumlu alanını değiştirse bile kayıt kendi üzerine düşer
        $this->as('uye')->post($this->url('/crm/sirketler'), ['name' => 'Kendi Ltd', 'owner_membership_id' => $this->m['sahip']->id])->assertRedirect();

        $this->inOrg($this->a);
        $this->assertSame($this->m['uye']->id, Company::where('name', 'Kendi Ltd')->value('owner_membership_id'));
    }

    public function test_crm_urun_adresi_kabugu_ve_girisi_acar(): void
    {
        config(['platform.own_organization' => 'kendimiz']);
        $own = Organization::create(['name' => 'Kendimiz AŞ', 'subdomain' => 'kendimiz', 'user_capacity' => 10]);
        app(CurrentOrganization::class)->clear();
        $subscription = Subscription::create(['organization_id' => $own->id]);
        SubscriptionItem::create(['organization_id' => $own->id, 'subscription_id' => $subscription->id, 'product_key' => 'crm', 'starts_at' => now()->subDay()->toDateString()]);
        app(CurrentOrganization::class)->clear();

        $user = User::create(['name' => 'Ic Kisi', 'email' => 'ic@test.com', 'password' => 'x']);
        $membership = Membership::create(['organization_id' => $own->id, 'user_id' => $user->id, 'role' => 'owner'])->fresh();
        ProductAccess::create(['organization_id' => $own->id, 'membership_id' => $membership->id, 'product_key' => 'crm', 'role' => 'manager']);

        $this->get($this->url('/giris', 'crm'))->assertOk()->assertSee('Webtymize CRM')->assertSee('Satış Fırsatları');

        $this->actingAs($user, 'web')->withSession([LoginController::SESSION_KEY => $own->id])
            ->get($this->url('/crm', 'crm'))->assertOk()->assertSee('Webtymize CRM')->assertSee('Şirketler')->assertSee('Kişiler');
    }
}
