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
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmFeedback;
use Modules\Hrm\Models\HrmGoal;
use Modules\Hrm\Models\HrmReview;
use Modules\Hrm\Models\HrmReviewCycle;
use Modules\Hrm\Models\HrmReviewForm;
use Modules\Hrm\Models\HrmReviewFormItem;
use Modules\Hrm\Models\HrmSetting;
use Tests\TestCase;

/** Modül 8 - Performans: hedefler, değerlendirme dönemleri, 360 gizliliği, sonuç görünürlüğü, geri bildirim, rapor ve A/B izolasyonu. */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];
    private HrmEmployee $pers;
    private HrmEmployee $mgr;
    private HrmEmployee $other;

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
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'performans' => true], 'features' => []]);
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

        $this->as('sahip')->get($this->url('/ik/performans/hedefler'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/performans/hedefler', 'firmab'))->assertOk();

        $this->inA();
        $this->mgr = HrmEmployee::create(['employee_number' => 'M1', 'first_name' => 'Mert', 'last_name' => 'Yönetici']);
        $this->pers = HrmEmployee::create(['employee_number' => 'P1', 'first_name' => 'Pınar', 'last_name' => 'Personel', 'membership_id' => $this->m['personel']->id, 'manager_id' => $this->mgr->id]);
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

    private function goal(array $extra = []): HrmGoal
    {
        $this->inA();

        return HrmGoal::create($extra + ['scope_type' => 'employee', 'employee_id' => $this->pers->id, 'title' => 'Satış hedefi', 'target_value' => 100, 'current_value' => 0, 'status' => 'active']);
    }

    /** Formu ve dönemi HTTP üzerinden kurar, dönemi açar. */
    private function openedCycle(): HrmReviewCycle
    {
        $this->as('ik')->post($this->url('/ik/performans/formlar'), ['name' => 'Yıllık form', 'items' => "İş kalitesi\nTakım çalışması"])->assertRedirect();
        $this->inA();
        $form = HrmReviewForm::where('name', 'Yıllık form')->firstOrFail();
        $this->as('ik')->post($this->url('/ik/performans/donemler'), ['name' => '2027 Değerlendirme', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'form_id' => $form->id])->assertRedirect();
        $this->inA();
        $cycle = HrmReviewCycle::where('name', '2027 Değerlendirme')->firstOrFail();
        $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/ac"))->assertRedirect();
        $this->inA();

        return $cycle->fresh();
    }

    private function scores(HrmReviewCycle $cycle, int $value = 4): array
    {
        return ['scores' => $cycle->form->items->mapWithKeys(fn ($i) => [$i->id => $value])->all(), 'comment' => 'Genel yorum'];
    }

    public function test_personel_hedefi_onaya_duser_yonetici_onaylar_ilerleme_tamamlar(): void
    {
        $this->as('personel')->post($this->url('/ik/performans/hedefler'), ['scope_type' => 'employee', 'employee_id' => $this->pers->id, 'title' => '', 'target_value' => 10])->assertSessionHasErrors('title');
        $this->as('personel')->post($this->url('/ik/performans/hedefler'), ['scope_type' => 'employee', 'employee_id' => $this->pers->id, 'title' => 'X', 'target_value' => 0])->assertSessionHasErrors('target_value');

        $this->as('personel')->post($this->url('/ik/performans/hedefler'), ['scope_type' => 'employee', 'employee_id' => $this->pers->id, 'title' => 'Kurs bitir', 'target_value' => 10, 'unit' => 'ders'])->assertRedirect();
        $this->inA();
        $goal = HrmGoal::where('title', 'Kurs bitir')->firstOrFail();
        $this->assertSame('pending', $goal->status);

        $this->as('personel')->post($this->url("/ik/performans/hedefler/{$goal->id}/onayla"))->assertForbidden();
        $this->as('ik')->post($this->url("/ik/performans/hedefler/{$goal->id}/onayla"))->assertRedirect();
        $this->inA();
        $this->assertSame('active', $goal->fresh()->status);

        $this->as('personel')->post($this->url("/ik/performans/hedefler/{$goal->id}/ilerleme"), ['value' => 4, 'note' => 'başladım'])->assertRedirect();
        $this->inA();
        $this->assertSame(40, $goal->fresh()->progress());

        $this->as('personel')->post($this->url("/ik/performans/hedefler/{$goal->id}/ilerleme"), ['value' => 10])->assertRedirect();
        $this->inA();
        $this->assertSame('completed', $goal->fresh()->status);
    }

    public function test_ik_baskasina_hedef_koyar_aktif_baslar_departman_hedefi_yalniz_yonetimde(): void
    {
        $this->as('ik')->post($this->url('/ik/performans/hedefler'), ['scope_type' => 'employee', 'employee_id' => $this->pers->id, 'title' => 'Müşteri sayısı', 'target_value' => 50])->assertRedirect();
        $this->inA();
        $this->assertSame('active', HrmGoal::where('title', 'Müşteri sayısı')->firstOrFail()->status);

        $this->as('personel')->post($this->url('/ik/performans/hedefler'), ['scope_type' => 'department', 'department_id' => 1, 'title' => 'Dep', 'target_value' => 5])->assertForbidden();
        $this->as('personel')->post($this->url('/ik/performans/hedefler'), ['scope_type' => 'employee', 'employee_id' => $this->other->id, 'title' => 'Başkası', 'target_value' => 5])->assertSessionHasErrors('employee_id');
    }

    public function test_ozellik_kapaliyken_hedefler_acilmaz_ve_modul_kapaliysa_404(): void
    {
        $this->inA();
        HrmSetting::firstOrFail()->update(['features' => ['performans.hedef' => false]]);
        $this->as('ik')->get($this->url('/ik/performans/hedefler'))->assertNotFound();

        HrmSetting::firstOrFail()->update(['features' => [], 'modules' => ['personel' => true, 'performans' => false]]);
        $this->as('ik')->get($this->url('/ik/performans'))->assertNotFound();
    }

    public function test_donem_acilinca_oz_ve_yonetici_degerlendirmesi_atanir_gonderilen_degistirilemez(): void
    {
        $cycle = $this->openedCycle();
        $this->assertSame('open', $cycle->status);
        $this->assertTrue(HrmReview::where('cycle_id', $cycle->id)->where('type', 'self')->where('employee_id', $this->pers->id)->where('reviewer_id', $this->pers->id)->exists());
        $this->assertTrue(HrmReview::where('cycle_id', $cycle->id)->where('type', 'manager')->where('employee_id', $this->pers->id)->where('reviewer_id', $this->mgr->id)->exists());

        $self = HrmReview::where('cycle_id', $cycle->id)->where('type', 'self')->where('employee_id', $this->pers->id)->firstOrFail();
        $this->as('personel')->get($this->url("/ik/performans/degerlendirmelerim/{$self->id}"))->assertOk();

        $this->as('personel')->post($this->url("/ik/performans/degerlendirmelerim/{$self->id}"), ['scores' => []])->assertSessionHasErrors();
        $first = $cycle->form->items->first();
        $this->as('personel')->post($this->url("/ik/performans/degerlendirmelerim/{$self->id}"), ['scores' => [$first->id => 9]])->assertSessionHasErrors();

        $this->as('personel')->post($this->url("/ik/performans/degerlendirmelerim/{$self->id}"), $this->scores($cycle->load('form.items'), 4))->assertRedirect();
        $this->inA();
        $this->assertSame('submitted', $self->fresh()->status);
        $this->assertEquals(4.0, (float) $self->fresh()->score);

        $this->as('personel')->post($this->url("/ik/performans/degerlendirmelerim/{$self->id}"), $this->scores($cycle->load('form.items'), 1))->assertSessionHasErrors('review');
        $this->inA();
        $this->assertEquals(4.0, (float) $self->fresh()->score);
    }

    public function test_baskasinin_degerlendirmesi_acilmaz_kapali_donemde_gonderilmez(): void
    {
        $cycle = $this->openedCycle();
        $mgrReview = HrmReview::where('cycle_id', $cycle->id)->where('type', 'manager')->where('employee_id', $this->pers->id)->firstOrFail();

        $this->as('personel')->get($this->url("/ik/performans/degerlendirmelerim/{$mgrReview->id}"))->assertNotFound();

        $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/kapat"))->assertRedirect();
        $this->inA();
        $self = HrmReview::where('cycle_id', $cycle->id)->where('type', 'self')->where('employee_id', $this->pers->id)->firstOrFail();
        $this->as('personel')->post($this->url("/ik/performans/degerlendirmelerim/{$self->id}"), $this->scores($cycle->load('form.items')))->assertSessionHasErrors('review');
        $this->inA();
        $this->assertSame('pending', $self->fresh()->status);
    }

    public function test_donem_ve_form_yonetimi_yalniz_yonetimde(): void
    {
        $this->as('personel')->post($this->url('/ik/performans/formlar'), ['name' => 'X', 'items' => 'A'])->assertForbidden();
        $this->as('personel')->get($this->url('/ik/performans/formlar'))->assertForbidden();
        $this->as('personel')->post($this->url('/ik/performans/donemler'), ['name' => 'X', 'start_date' => '2027-01-01', 'end_date' => '2027-02-01', 'form_id' => 1])->assertForbidden();
        $this->as('personel')->put($this->url('/ik/performans/gorunurluk'), ['visibility' => 'employee'])->assertForbidden();
        $this->as('ik')->put($this->url('/ik/performans/gorunurluk'), ['visibility' => 'employee'])->assertForbidden();

        $this->as('sahip')->put($this->url('/ik/performans/gorunurluk'), ['visibility' => 'x'])->assertSessionHasErrors('visibility');
        $this->as('sahip')->put($this->url('/ik/performans/gorunurluk'), ['visibility' => 'employee'])->assertRedirect();
        $this->inA();
        $this->assertSame('employee', HrmSetting::firstOrFail()->review_results_visibility);
    }

    public function test_sonuc_gorunurlugu_ayara_ve_donem_durumuna_baglidir(): void
    {
        $cycle = $this->openedCycle();
        $url = $this->url("/ik/performans/sonuc/{$cycle->id}/{$this->pers->id}");

        $this->as('ik')->get($url)->assertOk();

        // Varsayılan "manager": çalışan kendi sonucunu göremez.
        $this->as('personel')->get($url)->assertNotFound();

        $this->inA();
        HrmSetting::firstOrFail()->update(['review_results_visibility' => 'employee']);
        // Dönem açıkken hâlâ kapalı.
        $this->as('personel')->get($url)->assertNotFound();

        $this->inA();
        $cycle->update(['status' => 'closed']);
        $this->as('personel')->get($url)->assertOk();
        // Başkasının sonucu yine görünmez.
        $this->as('personel')->get($this->url("/ik/performans/sonuc/{$cycle->id}/{$this->other->id}"))->assertNotFound();

        $this->inA();
        HrmSetting::firstOrFail()->update(['review_results_visibility' => 'hr']);
        $this->as('personel')->get($url)->assertNotFound();
        $this->as('ik')->get($url)->assertOk();
    }

    public function test_360_tek_yanit_gizlenir_yonetim_gorur_ve_degerlendiren_adi_calisana_gosterilmez(): void
    {
        $cycle = $this->openedCycle();
        $this->inA();
        $cycle->update(['status' => 'closed']);
        HrmSetting::firstOrFail()->update(['review_results_visibility' => 'employee']);
        $review = HrmReview::create(['cycle_id' => $cycle->id, 'employee_id' => $this->pers->id, 'reviewer_id' => $this->other->id, 'type' => 'peer', 'status' => 'submitted', 'score' => 5, 'comment' => 'gizli-ekip-yorumu', 'submitted_at' => now()]);
        foreach ($cycle->load('form.items')->form->items as $item) {
            $review->answers()->create(['item_id' => $item->id, 'score' => 5]);
        }

        $url = $this->url("/ik/performans/sonuc/{$cycle->id}/{$this->pers->id}");
        $this->as('personel')->get($url)->assertOk()->assertSee('Gizlilik için en az 2 yanıt gerekir')->assertDontSee('gizli-ekip-yorumu')->assertDontSee('Oya Diğer');
        $this->as('ik')->get($url)->assertOk()->assertSee('gizli-ekip-yorumu')->assertSee('Oya Diğer');

        // İkinci yanıtla ortalama çalışana da görünür.
        $this->inA();
        HrmReview::create(['cycle_id' => $cycle->id, 'employee_id' => $this->pers->id, 'reviewer_id' => $this->mgr->id, 'type' => 'peer', 'status' => 'submitted', 'score' => 3, 'submitted_at' => now()]);
        $this->as('personel')->get($url)->assertOk()->assertDontSee('Gizlilik için en az 2 yanıt gerekir');
    }

    public function test_360_atama_ozellik_ve_kurallar(): void
    {
        $cycle = $this->openedCycle();
        $payload = ['employee_id' => $this->pers->id, 'reviewer_id' => $this->other->id, 'type' => 'peer'];

        $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/atama"), $payload)->assertRedirect();
        $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/atama"), $payload)->assertSessionHasErrors('reviewer_id');
        $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/atama"), ['employee_id' => $this->pers->id, 'reviewer_id' => $this->pers->id, 'type' => 'peer'])->assertSessionHasErrors('reviewer_id');
        $this->as('personel')->post($this->url("/ik/performans/donemler/{$cycle->id}/atama"), $payload)->assertForbidden();

        $this->inA();
        HrmSetting::firstOrFail()->update(['features' => ['performans.derece_360' => false]]);
        $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/atama"), ['employee_id' => $this->pers->id, 'reviewer_id' => $this->mgr->id, 'type' => 'subordinate'])->assertNotFound();
    }

    public function test_geri_bildirim_gorunurlugu_ve_tur_sinirlari(): void
    {
        $this->as('ik')->post($this->url('/ik/performans/geri-bildirim'), ['employee_id' => $this->pers->id, 'kind' => 'feedback', 'body' => 'gizli-ik-notu', 'visible_to_employee' => '0'])->assertRedirect();
        $this->as('ik')->post($this->url('/ik/performans/geri-bildirim'), ['employee_id' => $this->pers->id, 'kind' => 'meeting', 'body' => 'acik-gorusme-notu'])->assertRedirect();

        $this->as('personel')->get($this->url('/ik/performans/geri-bildirim'))->assertOk()->assertDontSee('gizli-ik-notu')->assertSee('acik-gorusme-notu');

        // Personel yalnızca "geri bildirim" türünde, yöneticisi için kayıt açabilir.
        $this->as('personel')->post($this->url('/ik/performans/geri-bildirim'), ['employee_id' => $this->pers->id, 'kind' => 'suggestion', 'body' => 'x'])->assertSessionHasErrors();
        $this->as('personel')->post($this->url('/ik/performans/geri-bildirim'), ['employee_id' => $this->other->id, 'kind' => 'feedback', 'body' => 'x'])->assertSessionHasErrors('employee_id');
        $this->as('personel')->post($this->url('/ik/performans/geri-bildirim'), ['employee_id' => $this->mgr->id, 'kind' => 'feedback', 'body' => 'yoneticime-notum'])->assertRedirect();

        $this->inA();
        $mine = HrmFeedback::where('body', 'yoneticime-notum')->firstOrFail();
        $theirs = HrmFeedback::where('body', 'gizli-ik-notu')->firstOrFail();
        $this->as('personel')->delete($this->url("/ik/performans/geri-bildirim/{$theirs->id}"))->assertNotFound();
        $this->as('personel')->delete($this->url("/ik/performans/geri-bildirim/{$mine->id}"))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmFeedback::find($mine->id));
    }

    public function test_rapor_ve_csv_disa_aktarma_yetkisi_ve_formul_korumasi(): void
    {
        $cycle = $this->openedCycle();
        $this->inA();
        $this->pers->update(['first_name' => '=Pınar']);

        $this->as('ik')->get($this->url("/ik/performans/rapor?donem={$cycle->id}"))->assertOk()->assertSee('Departman bazlı');
        $this->as('personel')->get($this->url("/ik/performans/rapor/disa-aktar?donem={$cycle->id}"))->assertForbidden();

        $csv = $this->as('ik')->get($this->url("/ik/performans/rapor/disa-aktar?donem={$cycle->id}"))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=Pınar", $csv);
        $this->assertStringContainsString('Genel puan', $csv);
    }

    public function test_donem_yokken_rapor_sekmesi_404_vermez_bos_durum_gosterir(): void
    {
        $this->inA();
        HrmReviewCycle::query()->delete();

        $this->as('ik')->get($this->url('/ik/performans/rapor'))->assertOk()->assertSee('Henüz değerlendirme dönemi yok');
        $this->as('personel')->get($this->url('/ik/performans/rapor'))->assertOk()->assertSee('Henüz değerlendirme dönemi yok');
    }

    public function test_calisan_raporda_yalniz_kendini_gorur(): void
    {
        $cycle = $this->openedCycle();
        $this->inA();
        $cycle->update(['status' => 'closed']);
        HrmSetting::firstOrFail()->update(['review_results_visibility' => 'employee']);

        $this->as('personel')->get($this->url("/ik/performans/rapor?donem={$cycle->id}"))->assertOk()->assertSee('Pınar Personel')->assertDontSee('Oya Diğer');
    }

    public function test_firma_izolasyonu_hedef_donem_ve_sonuc_baska_firmaya_gorunmez(): void
    {
        $goal = $this->goal();
        $cycle = $this->openedCycle();

        $this->as('bsahip')->get($this->url("/ik/performans/hedefler/{$goal->id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->post($this->url("/ik/performans/hedefler/{$goal->id}/iptal", 'firmab'))->assertNotFound();
        $this->as('bsahip')->get($this->url("/ik/performans/donemler/{$cycle->id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->post($this->url("/ik/performans/donemler/{$cycle->id}/kapat", 'firmab'))->assertNotFound();
        $this->as('bsahip')->get($this->url("/ik/performans/sonuc/{$cycle->id}/{$this->pers->id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->get($this->url('/ik/performans/hedefler', 'firmab'))->assertOk()->assertDontSee('Satış hedefi');

        $this->inB();
        $this->assertSame(0, HrmGoal::count());
        $this->assertSame(0, HrmReviewCycle::count());
        $this->assertSame(0, HrmReview::count());

        $this->inA();
        $this->assertSame('active', $goal->fresh()->status);
        $this->assertSame('open', $cycle->fresh()->status);
    }

    public function test_olmayan_kayitlar_404_ve_madde_ekleme(): void
    {
        $this->as('ik')->get($this->url('/ik/performans/hedefler/99999'))->assertNotFound();
        $this->as('ik')->get($this->url('/ik/performans/donemler/99999'))->assertNotFound();

        $this->as('ik')->post($this->url('/ik/performans/formlar'), ['name' => 'F1', 'items' => "A\nB\n\nA"])->assertRedirect();
        $this->inA();
        $form = HrmReviewForm::where('name', 'F1')->firstOrFail();
        $before = HrmReviewFormItem::where('form_id', $form->id)->count();
        $this->as('ik')->post($this->url("/ik/performans/formlar/{$form->id}/madde"), ['items' => 'C'])->assertRedirect();
        $this->inA();
        $this->assertSame($before + 1, HrmReviewFormItem::where('form_id', $form->id)->count());
        $this->as('ik')->post($this->url('/ik/performans/formlar'), ['name' => 'F1', 'items' => 'Z'])->assertSessionHasErrors('name');
    }
}
