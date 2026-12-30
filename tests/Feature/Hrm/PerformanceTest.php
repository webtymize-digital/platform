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
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmFeedback;
use Modules\Hrm\Models\HrmReview;
use Modules\Hrm\Models\HrmReviewCycle;
use Modules\Hrm\Models\HrmReviewForm;
use Modules\Hrm\Models\HrmReviewAnswer;
use Modules\Hrm\Models\HrmReviewFormItem;
use Modules\Hrm\Models\HrmSetting;
use Tests\TestCase;

/** Modül 8 - Performans: göstergeler, dönemler (departman + tür), 0-100 puan, yönetici yetkisi, geri bildirim, rapor ve A/B izolasyonu. */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];
    private HrmDepartment $medya;
    private HrmDepartment $yazilim;
    private HrmEmployee $pers;
    private HrmEmployee $mgr;
    private HrmEmployee $other;
    private HrmEmployee $ikEmp;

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

        $this->as('sahip')->get($this->url('/ik/performans/degerlendirmelerim'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/performans/degerlendirmelerim', 'firmab'))->assertOk();

        $this->inA();
        $this->medya = HrmDepartment::create(['name' => 'Medya ve Tasarım']);
        $this->yazilim = HrmDepartment::create(['name' => 'Yazılım ve Teknoloji']);
        $this->mgr = HrmEmployee::create(['employee_number' => 'M1', 'first_name' => 'Mert', 'last_name' => 'Yönetici', 'department_id' => $this->medya->id]);
        $this->pers = HrmEmployee::create(['employee_number' => 'P1', 'first_name' => 'Pınar', 'last_name' => 'Personel', 'department_id' => $this->medya->id, 'membership_id' => $this->m['personel']->id, 'manager_id' => $this->mgr->id]);
        $this->other = HrmEmployee::create(['employee_number' => 'P2', 'first_name' => 'Oya', 'last_name' => 'Diğer', 'department_id' => $this->yazilim->id, 'manager_id' => $this->mgr->id]);
        $this->ikEmp = HrmEmployee::create(['employee_number' => 'I1', 'first_name' => 'İlker', 'last_name' => 'İk', 'department_id' => $this->medya->id, 'membership_id' => $this->m['ik']->id, 'manager_id' => $this->mgr->id]);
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

    /** Medya departmanı için göstergeleri HTTP üzerinden kurar. */
    private function indicators(string $self = "İş kalitesi\nTakım çalışması", string $manager = "Sorumluluk alma\nGelişime açıklık"): HrmReviewForm
    {
        $this->inA();
        $this->as('ik')->post($this->url('/ik/performans/gostergeler'), ['department_id' => $this->medya->id, 'description' => 'Medya göstergeleri', 'self_items' => $self, 'manager_items' => $manager])->assertRedirect();
        $this->inA();

        return HrmReviewForm::where('department_id', $this->medya->id)->firstOrFail();
    }

    /** Göstergeleri, dönemi (öz ya da manager) kurar ve isteniyorsa 'ik' hesabıyla aktifleştirir. */
    private function cycle(string $type = 'self', bool $open = true): HrmReviewCycle
    {
        $form = HrmReviewForm::where('department_id', $this->medya->id)->first() ?? $this->indicators();
        $this->as('ik')->post($this->url('/ik/performans/donemler'), ['name' => '2027 '.$type, 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'form_id' => $form->id, 'type' => $type])->assertRedirect();
        $this->inA();
        $cycle = HrmReviewCycle::where('name', '2027 '.$type)->firstOrFail();
        if ($open) {
            $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/ac"))->assertRedirect();
            $this->inA();
        }

        return $cycle->fresh();
    }

    private function review(HrmReviewCycle $cycle, string $type, HrmEmployee $subject): HrmReview
    {
        return HrmReview::where('cycle_id', $cycle->id)->where('type', $type)->where('employee_id', $subject->id)->firstOrFail();
    }

    private function scores(HrmReviewCycle $cycle, string $type, int $value = 80): array
    {
        return ['scores' => $cycle->form()->first()->load('items')->itemsFor($type)->mapWithKeys(fn ($i) => [$i->id => $value])->all(), 'comment' => 'Genel yorum'];
    }

    // ── Performans göstergeleri ──

    public function test_gostergeler_departmana_baglanir_oz_ve_yonetici_listeleri_ayridir(): void
    {
        $form = $this->indicators();

        $this->assertSame('Medya ve Tasarım', $form->name);
        $this->assertSame(['İş kalitesi', 'Takım çalışması'], $form->itemsFor('self')->pluck('title')->all());
        $this->assertSame(['Sorumluluk alma', 'Gelişime açıklık'], $form->itemsFor('manager')->pluck('title')->all());

        $page = $this->as('ik')->get($this->url('/ik/performans/gostergeler'))->assertOk();
        $page->assertSee('Performans Göstergeleri')->assertSee('Anahtar Performans Göstergeleri')->assertSee('Düzenle')->assertSee('Pasif Yap')->assertSee('Sil')
            ->assertDontSee('Madde Ekle')->assertDontSee('Her madde 1');
        $page->assertDontSee('<option value="'.$this->medya->id.'"', false);    // göstergesi olan departman listede kalmaz
        $page->assertSee('<option value="'.$this->yazilim->id.'"', false);

        // Aynı departman için ikinci set ve boş set reddedilir
        $this->as('ik')->post($this->url('/ik/performans/gostergeler'), ['department_id' => $this->medya->id, 'self_items' => 'X'])->assertSessionHasErrors('department_id');
        $this->as('ik')->post($this->url('/ik/performans/gostergeler'), ['department_id' => $this->yazilim->id])->assertSessionHasErrors('self_items');
    }

    public function test_gosterge_duzenleme_silme_ve_pasif_yapma(): void
    {
        $form = $this->indicators();

        $this->as('ik')->get($this->url("/ik/performans/gostergeler/{$form->id}/duzenle"))->assertOk()->assertSee('İş kalitesi')->assertSee('Sorumluluk alma');
        $this->as('ik')->put($this->url("/ik/performans/gostergeler/{$form->id}"), ['description' => 'Yeni açıklama', 'self_items' => "İş kalitesi\nİletişim", 'manager_items' => 'Sorumluluk alma'])->assertRedirect();
        $this->inA();
        $form = $form->fresh()->load('items');
        $this->assertSame('Yeni açıklama', $form->description);
        $this->assertSame(['İş kalitesi', 'İletişim'], $form->itemsFor('self')->pluck('title')->all());
        $this->assertSame(['Sorumluluk alma'], $form->itemsFor('manager')->pluck('title')->all());
        $this->assertSame('Medya ve Tasarım', $form->name);

        $this->as('ik')->put($this->url("/ik/performans/gostergeler/{$form->id}/durum"))->assertRedirect();
        $this->inA();
        $this->assertFalse($form->fresh()->is_active);

        $this->as('ik')->delete($this->url("/ik/performans/gostergeler/{$form->id}"))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmReviewForm::find($form->id));
        $this->assertSame(0, HrmReviewFormItem::count());
    }

    public function test_donemde_kullanilan_gosterge_silinmez_puanlanmis_gosterge_arsivlenir(): void
    {
        $cycle = $this->cycle('self');
        $form = $cycle->form;

        $this->as('ik')->delete($this->url("/ik/performans/gostergeler/{$form->id}"))->assertSessionHasErrors('indicator');
        $this->inA();
        $this->assertNotNull(HrmReviewForm::find($form->id));

        $self = $this->review($cycle, 'self', $this->pers);
        $this->as('personel')->post($this->url("/ik/performans/degerlendirmelerim/{$self->id}"), $this->scores($cycle, 'self'))->assertRedirect();

        // Puanlanmış gösterge listeden çıkarılınca silinmez, arşivlenir; geçmiş sonuç korunur
        $this->as('ik')->put($this->url("/ik/performans/gostergeler/{$form->id}"), ['self_items' => 'Takım çalışması', 'manager_items' => "Sorumluluk alma\nGelişime açıklık"])->assertRedirect();
        $this->inA();
        $archived = HrmReviewFormItem::where('form_id', $form->id)->where('title', 'İş kalitesi')->firstOrFail();
        $this->assertNotNull($archived->archived_at);
        $this->assertSame(1, HrmReviewAnswer::where('item_id', $archived->id)->count());
        $this->as('ik')->get($this->url("/ik/performans/sonuc/{$cycle->id}/{$this->pers->id}"))->assertOk()->assertSee('İş kalitesi');
        $this->assertSame(['Takım çalışması'], $form->fresh()->load('items')->itemsFor('self')->pluck('title')->all());
    }

    public function test_gosterge_yonetimi_yalniz_yonetimde_ve_eski_adres_yonlenir(): void
    {
        $this->as('personel')->get($this->url('/ik/performans/gostergeler'))->assertForbidden();
        $this->as('personel')->post($this->url('/ik/performans/gostergeler'), ['department_id' => $this->medya->id, 'self_items' => 'A'])->assertForbidden();
        $this->as('ik')->get($this->url('/ik/performans/formlar'))->assertRedirect($this->url('/ik/performans/gostergeler'));
        $this->as('ik')->get($this->url('/ik/performans/hedefler'))->assertNotFound();
    }

    // ── Dönemler ──

    public function test_donem_olusturma_departman_ve_tur_kontrolu(): void
    {
        $form = $this->indicators('A', '');   // yönetici göstergesi yok

        $this->as('ik')->get($this->url('/ik/performans/donemler'))->assertOk()->assertSee('Medya ve Tasarım (1 gösterge)')->assertSee('Departman')->assertDontSee('Sonuçları Kimler Görsün');
        $this->as('ik')->post($this->url('/ik/performans/donemler'), ['name' => 'D', 'start_date' => '2027-01-01', 'end_date' => '2027-02-01', 'form_id' => $form->id, 'type' => 'manager'])->assertSessionHasErrors('type');
        $this->as('ik')->post($this->url('/ik/performans/donemler'), ['name' => 'D', 'start_date' => '2027-01-01', 'end_date' => '2027-02-01', 'form_id' => $form->id, 'type' => 'peer'])->assertSessionHasErrors('type');
        $this->as('ik')->post($this->url('/ik/performans/donemler'), ['name' => 'D', 'start_date' => '2027-01-01', 'end_date' => '2027-02-01', 'form_id' => $form->id, 'type' => 'self'])->assertRedirect();
        $this->inA();
        $c = HrmReviewCycle::firstOrFail();
        $this->assertSame($this->medya->id, $c->department_id);
        $this->assertSame('self', $c->type);
        $this->assertSame('draft', $c->status);
    }

    public function test_oz_donemi_yalniz_secilen_departmana_oz_degerlendirme_atar_aktiflestireni_haric_tutar(): void
    {
        $cycle = $this->cycle('self');

        $this->assertSame('open', $cycle->status);
        $this->assertTrue(HrmReview::where('cycle_id', $cycle->id)->where('type', 'self')->where('employee_id', $this->pers->id)->where('reviewer_id', $this->pers->id)->exists());
        $this->assertTrue(HrmReview::where('cycle_id', $cycle->id)->where('type', 'self')->where('employee_id', $this->mgr->id)->exists());
        $this->assertFalse(HrmReview::where('cycle_id', $cycle->id)->where('employee_id', $this->other->id)->exists(), 'Başka departman dahil edilmemeli');
        $this->assertFalse(HrmReview::where('cycle_id', $cycle->id)->where('employee_id', $this->ikEmp->id)->exists(), 'Aktifleştirene değerlendirme açılmamalı');
        $this->assertFalse(HrmReview::where('cycle_id', $cycle->id)->where('type', 'manager')->exists(), 'Öz dönemde yönetici değerlendirmesi açılmamalı');
    }

    public function test_performans_donemi_yalniz_yonetici_degerlendirmesi_atar(): void
    {
        $cycle = $this->cycle('manager');

        $this->assertTrue(HrmReview::where('cycle_id', $cycle->id)->where('type', 'manager')->where('employee_id', $this->pers->id)->where('reviewer_id', $this->mgr->id)->exists());
        $this->assertFalse(HrmReview::where('cycle_id', $cycle->id)->where('type', 'self')->exists());
        $this->assertFalse(HrmReview::where('cycle_id', $cycle->id)->where('employee_id', $this->other->id)->exists());
        $this->assertFalse(HrmReview::where('cycle_id', $cycle->id)->where('employee_id', $this->ikEmp->id)->exists());
    }

    public function test_donem_aktiflestirme_pasiflestirme_ve_silme(): void
    {
        $cycle = $this->cycle('self', false);
        $page = $this->as('ik')->get($this->url('/ik/performans/donemler'))->assertOk();
        $page->assertSee('Dönemi Aktifleştir')->assertDontSee('Dönemi Aç')->assertSee('Sil')->assertSee('Taslak');

        $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/ac"))->assertRedirect();
        $this->inA();
        $this->as('ik')->get($this->url('/ik/performans/donemler'))->assertSee('Dönemi Pasifleştir')->assertSee('Aktif');
        $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/ac"))->assertSessionHasErrors('cycle');

        $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/kapat"))->assertRedirect();
        $this->inA();
        $this->assertSame('closed', $cycle->fresh()->status);
        $this->as('ik')->get($this->url('/ik/performans/donemler'))->assertSee('Pasif')->assertSee('Dönemi Aktifleştir');

        $count = HrmReview::where('cycle_id', $cycle->id)->count();
        $this->assertGreaterThan(0, $count);
        $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/ac"))->assertRedirect();   // yeniden aktifleştirme çift kayıt açmaz
        $this->inA();
        $this->assertSame($count, HrmReview::where('cycle_id', $cycle->id)->count());

        $this->as('personel')->delete($this->url("/ik/performans/donemler/{$cycle->id}"))->assertForbidden();
        $this->as('ik')->delete($this->url("/ik/performans/donemler/{$cycle->id}"))->assertRedirect();
        $this->inA();
        $this->assertNull(HrmReviewCycle::find($cycle->id));
        $this->assertSame(0, HrmReview::count());
    }

    // ── Değerlendirme doldurma ──

    public function test_oz_ve_yonetici_formlari_farkli_gostergelerle_acilir(): void
    {
        $oz = $this->cycle('self');
        $yon = $this->cycle('manager');

        $selfPage = $this->as('personel')->get($this->url('/ik/performans/degerlendirmelerim/'.$this->review($oz, 'self', $this->pers)->id))->assertOk();
        $selfPage->assertSee('Takım çalışması')->assertDontSee('Sorumluluk alma');

        $mgrReview = $this->review($yon, 'manager', $this->pers);
        $this->assertSame($this->mgr->id, $mgrReview->reviewer_id);
    }

    public function test_puan_0_100_arasinda_sayi_olarak_girilir_gonderilen_degistirilemez(): void
    {
        $cycle = $this->cycle('self');
        $self = $this->review($cycle, 'self', $this->pers);
        $url = $this->url("/ik/performans/degerlendirmelerim/{$self->id}");
        $first = $cycle->form->items->first();

        $page = $this->as('personel')->get($url)->assertOk();
        $page->assertSee('type="number"', false)->assertSee('max="100"', false)->assertSee('placeholder="Değerlendirme"', false)
            ->assertDontSee('Yorum (isteğe bağlı)')->assertDontSee('1 (çok zayıf)')->assertDontSee('type="radio"', false);

        $this->as('personel')->post($url, ['scores' => []])->assertSessionHasErrors();
        $this->as('personel')->post($url, ['scores' => [$first->id => 101]])->assertSessionHasErrors();
        $this->as('personel')->post($url, ['scores' => [$first->id => -1]])->assertSessionHasErrors();
        $this->as('personel')->post($url, ['scores' => [$first->id => 'abc']])->assertSessionHasErrors();

        $items = $cycle->form->itemsFor('self');
        $this->as('personel')->post($url, ['scores' => [$items[0]->id => 0, $items[1]->id => 100], 'comments' => [$items[0]->id => 'Zayıf yön'], 'comment' => 'Genel'])->assertRedirect();
        $this->inA();
        $this->assertSame('submitted', $self->fresh()->status);
        $this->assertEquals(50.0, (float) $self->fresh()->score);
        $this->assertSame(0, (int) HrmReviewAnswer::where('review_id', $self->id)->where('item_id', $items[0]->id)->value('score'));

        $this->as('personel')->post($url, $this->scores($cycle, 'self', 10))->assertSessionHasErrors('review');
        $this->inA();
        $this->assertEquals(50.0, (float) $self->fresh()->score);
    }

    public function test_baskasinin_degerlendirmesi_acilmaz_ve_gonderilemez(): void
    {
        $cycle = $this->cycle('manager');
        $mgrReview = $this->review($cycle, 'manager', $this->pers);

        $this->as('personel')->get($this->url("/ik/performans/degerlendirmelerim/{$mgrReview->id}"))->assertNotFound();
        $this->as('personel')->post($this->url("/ik/performans/degerlendirmelerim/{$mgrReview->id}"), $this->scores($cycle, 'manager'))->assertNotFound();
        $this->as('personel')->get($this->url('/ik/performans/degerlendirmelerim'))->assertOk()->assertDontSee('Yönetici değerlendirmesi');

        $this->inA();
        $this->assertSame('pending', $mgrReview->fresh()->status);
    }

    public function test_pasif_donemde_degerlendirme_gonderilmez(): void
    {
        $cycle = $this->cycle('self');
        $self = $this->review($cycle, 'self', $this->pers);

        $this->as('ik')->post($this->url("/ik/performans/donemler/{$cycle->id}/kapat"))->assertRedirect();
        $this->inA();
        $this->as('personel')->post($this->url("/ik/performans/degerlendirmelerim/{$self->id}"), $this->scores($cycle, 'self'))->assertSessionHasErrors('review');
        $this->inA();
        $this->assertSame('pending', $self->fresh()->status);
    }

    public function test_degerlendirmelerim_sayfasi_degerlendirilen_ve_tarih_sutunu_gosterir(): void
    {
        $cycle = $this->cycle('self');

        $this->as('personel')->get($this->url('/ik/performans/degerlendirmelerim'))->assertOk()->assertSee('Değerlendirilen')->assertDontSee('Kimi değerlendiriyorsunuz')->assertSee('Tarih')
            ->assertSee($this->review($cycle, 'self', $this->pers)->created_at->timezone('Europe/Istanbul')->format('d.m.Y'))->assertSee('Kendiniz');
    }

    // ── Raporlar ve yetki ──

    public function test_kullanici_hesabi_rapor_sonuc_donem_ve_gosterge_sayfalarini_goremez(): void
    {
        $cycle = $this->cycle('manager');

        foreach (['/ik/performans/rapor', "/ik/performans/rapor?donem={$cycle->id}", "/ik/performans/sonuc/{$cycle->id}/{$this->pers->id}"] as $path) {
            $this->as('personel')->get($this->url($path))->assertNotFound();
        }
        $this->as('personel')->get($this->url("/ik/performans/rapor/disa-aktar?donem={$cycle->id}"))->assertForbidden();
        $this->as('personel')->get($this->url('/ik/performans/donemler'))->assertForbidden();
        $this->as('personel')->get($this->url('/ik/performans/degerlendirmelerim'))->assertOk()->assertDontSee('>Raporlar<', false)->assertDontSee('>Dönemler<', false)->assertDontSee('Performans Göstergeleri');
    }

    public function test_yonetici_raporu_sonuc_ve_csv_gorur_hedef_ekip_arkadasi_ast_yok(): void
    {
        $cycle = $this->cycle('manager');
        $this->inA();
        $this->pers->update(['first_name' => '=Pınar']);
        $review = $this->review($cycle, 'manager', $this->pers);
        // Yönetici değerlendirmesini doğrudan kaydet (değerlendiren Mert)
        $review->update(['status' => 'submitted', 'submitted_at' => now(), 'score' => 70, 'comment' => 'Yönetici yorumu']);
        foreach ($cycle->form->itemsFor('manager') as $item) {
            $review->answers()->create(['item_id' => $item->id, 'score' => 70]);
        }

        $page = $this->as('ik')->get($this->url("/ik/performans/rapor?donem={$cycle->id}"))->assertOk();
        $page->assertSee('Departman Bazlı')->assertSee('Personel Sonuçları')->assertSee('CSV İndir')->assertSee('70')
            ->assertDontSee('Ekip arkadaşı')->assertDontSee('Hedef gerçekleşme')->assertDontSee('ortalamalarının ortalamasıdır');
        $this->as('ik')->get($this->url('/ik/performans/degerlendirmelerim'))->assertSee('>Raporlar<', false)->assertDontSee('Rapor ve Sonuçlar');

        $this->as('ik')->get($this->url("/ik/performans/sonuc/{$cycle->id}/{$this->pers->id}"))->assertOk()->assertSee('Yönetici yorumu')->assertSee('Sorumluluk alma')->assertDontSee('Ekip arkadaşı')->assertDontSee('Dönem Hedefleri');

        $csv = $this->as('ik')->get($this->url("/ik/performans/rapor/disa-aktar?donem={$cycle->id}"))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=Pınar", $csv);
        $this->assertStringContainsString('Genel puan', $csv);
        $this->assertStringNotContainsString('Ekip arkadaşı', $csv);
        $this->assertStringNotContainsString('Hedef gerçekleşme', $csv);
    }

    public function test_donem_yokken_rapor_sekmesi_404_vermez_bos_durum_gosterir(): void
    {
        $this->inA();
        HrmReviewCycle::query()->delete();

        $this->as('ik')->get($this->url('/ik/performans/rapor'))->assertOk()->assertSee('Henüz değerlendirme dönemi yok');
        $this->as('personel')->get($this->url('/ik/performans/rapor'))->assertNotFound();
    }

    public function test_genel_bakista_hedef_kutusu_yok_ve_kisayollar_yeni_adlarda(): void
    {
        $this->cycle('self');

        $this->as('ik')->get($this->url('/ik/performans/genel-bakis'))->assertOk()->assertSee('Aktif Dönem')->assertSee('Performans Göstergeleri')->assertSee('Raporlar')
            ->assertDontSee('Aktif Hedefim')->assertDontSee('Onay Bekleyen Hedef');
    }

    // ── Geri bildirim ──

    public function test_geri_bildirim_gorunurlugu_ve_tur_sinirlari(): void
    {
        $this->as('ik')->post($this->url('/ik/performans/geri-bildirim'), ['employee_id' => $this->pers->id, 'kind' => 'feedback', 'body' => 'gizli-ik-notu', 'visible_to_employee' => '0'])->assertRedirect();
        $this->as('ik')->post($this->url('/ik/performans/geri-bildirim'), ['employee_id' => $this->pers->id, 'kind' => 'meeting', 'body' => 'acik-gorusme-notu'])->assertRedirect();

        $this->as('personel')->get($this->url('/ik/performans/geri-bildirim'))->assertOk()->assertDontSee('gizli-ik-notu')->assertSee('acik-gorusme-notu');
        $this->as('ik')->get($this->url('/ik/performans/geri-bildirim'))->assertOk()->assertSee('Kişi görebilsin')->assertSee('Yeni Kayıt');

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

    // ── Firma izolasyonu ──

    public function test_firma_izolasyonu_gosterge_donem_ve_sonuc_baska_firmaya_gorunmez(): void
    {
        $cycle = $this->cycle('manager');
        $form = $cycle->form;

        $this->as('bsahip')->get($this->url("/ik/performans/donemler/{$cycle->id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->post($this->url("/ik/performans/donemler/{$cycle->id}/kapat", 'firmab'))->assertNotFound();
        $this->as('bsahip')->delete($this->url("/ik/performans/donemler/{$cycle->id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->get($this->url("/ik/performans/sonuc/{$cycle->id}/{$this->pers->id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->get($this->url("/ik/performans/gostergeler/{$form->id}/duzenle", 'firmab'))->assertNotFound();
        $this->as('bsahip')->put($this->url("/ik/performans/gostergeler/{$form->id}", 'firmab'), ['self_items' => 'X'])->assertNotFound();
        $this->as('bsahip')->delete($this->url("/ik/performans/gostergeler/{$form->id}", 'firmab'))->assertNotFound();
        $this->as('bsahip')->post($this->url('/ik/performans/donemler', 'firmab'), ['name' => 'X', 'start_date' => '2027-01-01', 'end_date' => '2027-02-01', 'form_id' => $form->id, 'type' => 'self'])->assertSessionHasErrors('form_id');

        $this->inB();
        $this->assertSame(0, HrmReviewCycle::count());
        $this->assertSame(0, HrmReview::count());
        $this->assertSame(0, HrmReviewForm::count());

        $this->inA();
        $this->assertSame('open', $cycle->fresh()->status);
        $this->assertNotNull(HrmReviewForm::find($form->id));
    }

    public function test_olmayan_kayitlar_404(): void
    {
        $this->as('ik')->get($this->url('/ik/performans/donemler/99999'))->assertNotFound();
        $this->as('ik')->get($this->url('/ik/performans/gostergeler/99999/duzenle'))->assertNotFound();
    }
}
