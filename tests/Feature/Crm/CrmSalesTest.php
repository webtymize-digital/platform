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
use Modules\Crm\Models\Lead;
use Modules\Crm\Models\Opportunity;
use Modules\Crm\Models\Pipeline;
use Modules\Crm\Models\Stage;
use Modules\Crm\Support\CrmDefaults;
use Tests\TestCase;

/** CRM satış tarafı: potansiyel, çevirme, fırsat, satış hattı ve A/B firma izolasyonu. */
class CrmSalesTest extends TestCase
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
        CrmDefaults::ensure();
    }

    private function lead(string $name = 'Ali', string $ownerKey = 'sahip', ?Organization $org = null, array $extra = []): Lead
    {
        $this->inOrg($org ?? $this->a);

        return Lead::create($extra + ['first_name' => $name, 'last_name' => 'Veli', 'owner_membership_id' => $this->m[$ownerKey]->id, 'created_by_membership_id' => $this->m[$ownerKey]->id]);
    }

    private function opp(string $name = 'Fırsat 1', string $ownerKey = 'sahip', ?Organization $org = null, string $stageName = 'Görüşme'): Opportunity
    {
        $this->inOrg($org ?? $this->a);
        $stage = Stage::where('name', $stageName)->firstOrFail();

        return Opportunity::create(['name' => $name, 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'owner_membership_id' => $this->m[$ownerKey]->id, 'created_by_membership_id' => $this->m[$ownerKey]->id]);
    }

    public function test_varsayilanlar_ilk_kullanimda_olusur(): void
    {
        $this->as('sahip')->get($this->url('/crm/potansiyeller'))->assertOk();

        $this->inOrg($this->a);
        $this->assertSame(5, CrmOption::where('type', 'lead_status')->count());
        $this->assertSame(['Görüşme', 'Teklif', 'Kazanç', 'Kayıp'], Stage::orderBy('position')->pluck('name')->all());
        $this->assertSame(1, Pipeline::count());
    }

    public function test_potansiyel_olusturma_varsayilan_durum_ve_sorumlu(): void
    {
        $this->as('uye')->post($this->url('/crm/potansiyeller'), ['first_name' => 'Deniz', 'company_name' => 'Acme'])->assertRedirect();

        $this->inOrg($this->a);
        $lead = Lead::where('first_name', 'Deniz')->firstOrFail();
        $this->assertSame('Yeni', $lead->status->name);
        $this->assertSame($this->m['uye']->id, $lead->owner_membership_id);
    }

    public function test_kullanici_yalnizca_kendi_potansiyellerini_gorur(): void
    {
        $this->lead('Benimki', 'uye');
        $diger = $this->lead('Baskasinin', 'uye2');

        $this->as('uye')->get($this->url('/crm/potansiyeller'))->assertSee('Benimki')->assertDontSee('Baskasinin');
        $this->as('uye')->get($this->url('/crm/potansiyeller/'.$diger->id))->assertNotFound();
        $this->as('sahip')->get($this->url('/crm/potansiyeller'))->assertSee('Benimki')->assertSee('Baskasinin');
    }

    public function test_gorur_potansiyel_olusturamaz(): void
    {
        $this->as('gorur')->post($this->url('/crm/potansiyeller'), ['first_name' => 'X'])->assertForbidden();
    }

    public function test_cevrildi_durumu_elle_atanamaz(): void
    {
        $this->inOrg($this->a);
        $converted = CrmOption::where('type', 'lead_status')->where('flag', 'converted')->firstOrFail();

        $this->as('sahip')->post($this->url('/crm/potansiyeller'), ['first_name' => 'Hile', 'status_id' => $converted->id])->assertStatus(422);
    }

    public function test_potansiyel_yeni_kisi_sirket_ve_firsata_cevrilir(): void
    {
        $lead = $this->lead('Ayşe', 'sahip', null, ['company_name' => 'Yeni Ltd', 'email' => 'ayse@yeni.com']);
        $stage = Stage::where('name', 'Teklif')->firstOrFail();

        $this->as('sahip')->post($this->url('/crm/potansiyeller/'.$lead->id.'/cevir'), [
            'contact_mode' => 'new', 'company_mode' => 'new', 'create_opportunity' => '1', 'opp_name' => 'Yeni fırsat',
            'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'amount' => '1500.50',
        ])->assertRedirect();

        $this->inOrg($this->a);
        $lead->refresh();
        $this->assertNotNull($lead->converted_at);
        $this->assertSame('Çevrildi', $lead->status->name);
        $company = Company::where('name', 'Yeni Ltd')->firstOrFail();
        $contact = Contact::where('email', 'ayse@yeni.com')->firstOrFail();
        $opp = Opportunity::where('name', 'Yeni fırsat')->firstOrFail();
        $this->assertSame($company->id, $contact->company_id);
        $this->assertSame($contact->id, $opp->contact_id);
        $this->assertSame($lead->id, $opp->lead_id);
        $this->assertSame($opp->id, $lead->converted_opportunity_id);
        $this->assertSame('1500.50', (string) $opp->amount);

        // Geçmiş korunur: potansiyel silinmemiştir, çevrilenler filtresinde görünür
        $this->as('sahip')->get($this->url('/crm/potansiyeller?durum=cevrilen'))->assertSee('Ayşe');
        $this->as('sahip')->get($this->url('/crm/potansiyeller'))->assertDontSee('Ayşe');
    }

    public function test_cevirme_mevcut_kisi_ve_sirketi_kullanabilir_firsatsiz(): void
    {
        $this->inOrg($this->a);
        $company = Company::create(['name' => 'Var Ltd', 'owner_membership_id' => $this->m['sahip']->id]);
        $contact = Contact::create(['first_name' => 'Var', 'owner_membership_id' => $this->m['sahip']->id]);
        $lead = $this->lead('Mevcutla');

        $this->as('sahip')->post($this->url('/crm/potansiyeller/'.$lead->id.'/cevir'), [
            'contact_mode' => 'existing', 'contact_id' => $contact->id, 'company_mode' => 'existing', 'company_id' => $company->id,
        ])->assertRedirect();

        $this->inOrg($this->a);
        $lead->refresh();
        $this->assertSame($contact->id, $lead->converted_contact_id);
        $this->assertSame($company->id, $lead->converted_company_id);
        $this->assertNull($lead->converted_opportunity_id);
        $this->assertSame(1, Contact::count());
        $this->assertSame(0, Opportunity::count());
    }

    public function test_cevirmede_ayni_eposta_onay_ister(): void
    {
        $this->inOrg($this->a);
        Contact::create(['first_name' => 'Eski', 'email' => 'ayni@test.com', 'owner_membership_id' => $this->m['sahip']->id]);
        $lead = $this->lead('Yinelenen', 'sahip', null, ['email' => 'AYNI@test.com']);

        $payload = ['contact_mode' => 'new', 'company_mode' => 'none'];
        $this->as('sahip')->post($this->url('/crm/potansiyeller/'.$lead->id.'/cevir'), $payload)->assertSessionHas('duplicate');
        $this->inOrg($this->a);
        $this->assertNull($lead->fresh()->converted_at);

        $this->as('sahip')->post($this->url('/crm/potansiyeller/'.$lead->id.'/cevir'), $payload + ['yine_de' => '1'])->assertRedirect();
        $this->inOrg($this->a);
        $this->assertNotNull($lead->fresh()->converted_at);
        $this->assertSame(2, Contact::count());
    }

    public function test_cevrilen_potansiyel_tekrar_cevrilemez(): void
    {
        $lead = $this->lead('Bir kez', 'sahip', null, ['converted_at' => now()]);

        $this->as('sahip')->post($this->url('/crm/potansiyeller/'.$lead->id.'/cevir'), ['contact_mode' => 'new', 'company_mode' => 'none'])->assertSessionHas('error');
        $this->inOrg($this->a);
        $this->assertSame(0, Contact::count());
    }

    public function test_baskasinin_potansiyeli_cevrilemez(): void
    {
        $lead = $this->lead('Baskasi', 'uye2');

        $this->as('uye')->post($this->url('/crm/potansiyeller/'.$lead->id.'/cevir'), ['contact_mode' => 'new', 'company_mode' => 'none'])->assertNotFound();
    }

    public function test_cevirmede_gorunmeyen_sirket_kullanilamaz(): void
    {
        $this->inOrg($this->a);
        $gizli = Company::create(['name' => 'Gizli', 'owner_membership_id' => $this->m['uye2']->id, 'created_by_membership_id' => $this->m['uye2']->id]);
        $lead = $this->lead('Benim', 'uye');

        $this->as('uye')->post($this->url('/crm/potansiyeller/'.$lead->id.'/cevir'), ['contact_mode' => 'none', 'company_mode' => 'existing', 'company_id' => $gizli->id])->assertStatus(422);
    }

    public function test_firsat_olusturma_ve_asama_kurallari(): void
    {
        $this->as('sahip')->get($this->url('/crm/firsatlar'))->assertOk();
        $this->inOrg($this->a);
        $pipe = Pipeline::firstOrFail();
        $teklif = Stage::where('name', 'Teklif')->firstOrFail();
        $kazanc = Stage::where('name', 'Kazanç')->firstOrFail();

        $this->as('uye')->post($this->url('/crm/firsatlar'), ['name' => 'Büyük iş', 'pipeline_id' => $pipe->id, 'stage_id' => $teklif->id, 'amount' => '2500', 'currency' => 'TRY'])->assertRedirect();
        $this->inOrg($this->a);
        $opp = Opportunity::where('name', 'Büyük iş')->firstOrFail();
        $this->assertNull($opp->closed_at);

        $this->as('uye')->postJson($this->url('/crm/firsatlar/'.$opp->id.'/asama'), ['stage_id' => $kazanc->id])->assertOk()->assertJson(['ok' => true]);
        $this->inOrg($this->a);
        $this->assertSame($kazanc->id, $opp->fresh()->stage_id);
        $this->assertNotNull($opp->fresh()->closed_at);

        $this->as('uye')->postJson($this->url('/crm/firsatlar/'.$opp->id.'/asama'), ['stage_id' => $teklif->id])->assertOk();
        $this->inOrg($this->a);
        $this->assertNull($opp->fresh()->closed_at);
    }

    public function test_baska_hattin_asamasina_tasinamaz(): void
    {
        $opp = $this->opp();
        $this->inOrg($this->a);
        $second = Pipeline::create(['name' => 'Ikinci', 'position' => 2]);
        $foreign = Stage::create(['pipeline_id' => $second->id, 'name' => 'Baska', 'kind' => 'open', 'position' => 1]);

        $this->as('sahip')->postJson($this->url('/crm/firsatlar/'.$opp->id.'/asama'), ['stage_id' => $foreign->id])->assertStatus(422);
    }

    public function test_baska_firmanin_asamasi_kullanilamaz(): void
    {
        $this->inOrg($this->b);
        $bStage = Stage::where('name', 'Teklif')->firstOrFail();
        $opp = $this->opp();

        $this->as('sahip')->postJson($this->url('/crm/firsatlar/'.$opp->id.'/asama'), ['stage_id' => $bStage->id])->assertStatus(422);
        $this->as('sahip')->post($this->url('/crm/firsatlar'), ['name' => 'X', 'pipeline_id' => $bStage->pipeline_id, 'stage_id' => $bStage->id, 'currency' => 'TRY'])->assertStatus(422);
    }

    public function test_pano_ve_liste_gorunumu(): void
    {
        $this->opp('Panodaki fırsat');

        $this->as('sahip')->get($this->url('/crm/firsatlar'))->assertOk()->assertSee('Panodaki fırsat')->assertSee('Teklif')->assertSee('crBoard', false);
        $this->as('sahip')->get($this->url('/crm/firsatlar?gorunum=liste'))->assertOk()->assertSee('Panodaki fırsat')->assertDontSee('crBoard', false);
    }

    public function test_kullanici_baskasinin_firsatini_goremez_ve_tasiyamaz(): void
    {
        $opp = $this->opp('Gizli fırsat', 'uye2');
        $this->inOrg($this->a);
        $kazanc = Stage::where('name', 'Kazanç')->firstOrFail();

        $this->as('uye')->get($this->url('/crm/firsatlar'))->assertDontSee('Gizli fırsat');
        $this->as('uye')->get($this->url('/crm/firsatlar/'.$opp->id))->assertNotFound();
        $this->as('uye')->postJson($this->url('/crm/firsatlar/'.$opp->id.'/asama'), ['stage_id' => $kazanc->id])->assertNotFound();
        $this->as('gorur')->postJson($this->url('/crm/firsatlar/'.$this->opp('Gorur icin', 'gorur')->id.'/asama'), ['stage_id' => $kazanc->id])->assertNotFound();
    }

    public function test_silme_yalnizca_yonetici(): void
    {
        $lead = $this->lead('Silinecek', 'uye');
        $opp = $this->opp('Silinecek firsat', 'uye');

        $this->as('uye')->delete($this->url('/crm/potansiyeller/'.$lead->id))->assertForbidden();
        $this->as('uye')->delete($this->url('/crm/firsatlar/'.$opp->id))->assertForbidden();
        $this->as('sahip')->delete($this->url('/crm/potansiyeller/'.$lead->id))->assertRedirect();
        $this->as('sahip')->delete($this->url('/crm/firsatlar/'.$opp->id))->assertRedirect();

        $this->inOrg($this->a);
        $this->assertSame(0, Lead::count());
        $this->assertSame(0, Opportunity::count());
    }

    public function test_satis_hatti_ayarlari_yonetici_ve_silme_korumalari(): void
    {
        $this->as('uye')->get($this->url('/crm/ayarlar/satis-hatlari'))->assertForbidden();
        $this->as('sahip')->get($this->url('/crm/ayarlar/satis-hatlari'))->assertOk()->assertSee('Görüşme');

        $this->as('sahip')->post($this->url('/crm/ayarlar/satis-hatlari'), ['name' => 'Bayi'])->assertRedirect();
        $this->inOrg($this->a);
        $bayi = Pipeline::where('name', 'Bayi')->firstOrFail();
        $this->as('sahip')->post($this->url('/crm/ayarlar/satis-hatlari/'.$bayi->id.'/asama'), ['name' => 'İlk', 'kind' => 'open'])->assertRedirect();

        // İçinde fırsat olan aşama ve hat silinemez
        $opp = $this->opp('Dolu', 'sahip');
        $this->inOrg($this->a);
        $this->as('sahip')->delete($this->url('/crm/ayarlar/satis-hatlari/asama/'.$opp->stage_id))->assertSessionHas('error');
        $this->as('sahip')->delete($this->url('/crm/ayarlar/satis-hatlari/'.$opp->pipeline_id))->assertSessionHas('error');
        $this->inOrg($this->a);
        $this->assertTrue(Stage::whereKey($opp->stage_id)->exists());

        // Boş hat silinebilir
        $this->as('sahip')->delete($this->url('/crm/ayarlar/satis-hatlari/'.$bayi->id))->assertRedirect();
        $this->inOrg($this->a);
        $this->assertFalse(Pipeline::whereKey($bayi->id)->exists());
    }

    public function test_son_hat_silinemez(): void
    {
        $this->as('sahip')->get($this->url('/crm/firsatlar'));
        $this->inOrg($this->a);
        $pipe = Pipeline::firstOrFail();

        $this->as('sahip')->delete($this->url('/crm/ayarlar/satis-hatlari/'.$pipe->id))->assertSessionHas('error');
        $this->inOrg($this->a);
        $this->assertSame(1, Pipeline::count());
    }

    public function test_ana_sayfa_firsat_sayilari(): void
    {
        $this->opp('A1', 'sahip', null, 'Teklif');
        $this->opp('A2', 'sahip', null, 'Kazanç');
        $this->opp('A3', 'sahip', null, 'Kayıp');

        $this->as('sahip')->get($this->url('/crm'))->assertOk()->assertSee('Açık fırsat')->assertSee('Kazanılan fırsat')->assertSee('Kaybedilen fırsat');
    }

    public function test_hizli_arama_potansiyel_ve_firsat_bulur_gorulmeyeni_gizler(): void
    {
        $this->lead('Aranabilir', 'uye');
        $this->lead('Aranabilirgizli', 'uye2');
        $this->opp('Aranabilir fırsat', 'uye');

        $this->as('uye')->getJson($this->url('/crm/hizli-ara?q=Aranabilir'))->assertOk()->assertJsonCount(2, 'results')->assertJsonPath('results.0.group', 'Potansiyel')->assertJsonPath('results.1.group', 'Fırsat')->assertDontSee('Aranabilirgizli');
    }

    public function test_firma_izolasyonu_a_ve_b(): void
    {
        $la = $this->lead('AliA');
        $lb = $this->lead('BekirB', 'bsahip', $this->b);
        $oa = $this->opp('A fırsatı');
        $ob = $this->opp('B fırsatı', 'bsahip', $this->b);

        $this->as('sahip')->get($this->url('/crm/potansiyeller'))->assertSee('AliA')->assertDontSee('BekirB');
        $this->as('sahip')->get($this->url('/crm/firsatlar'))->assertSee('A fırsatı')->assertDontSee('B fırsatı');
        $this->as('sahip')->get($this->url('/crm/potansiyeller/'.$lb->id))->assertNotFound();
        $this->as('sahip')->get($this->url('/crm/firsatlar/'.$ob->id))->assertNotFound();
        $this->as('sahip')->post($this->url('/crm/potansiyeller/'.$lb->id.'/cevir'), ['contact_mode' => 'new', 'company_mode' => 'none'])->assertNotFound();
        $this->as('sahip')->delete($this->url('/crm/firsatlar/'.$ob->id))->assertNotFound();

        $this->as('bsahip')->get($this->url('/crm/potansiyeller/'.$la->id, 'firmab'))->assertNotFound();
        $this->as('bsahip')->get($this->url('/crm/firsatlar/'.$oa->id, 'firmab'))->assertNotFound();

        // Her firmanın kendi satış hattı vardır
        $this->inOrg($this->a);
        $this->assertSame(1, Pipeline::count());
        $this->inOrg($this->b);
        $this->assertSame(1, Pipeline::count());
    }
}
