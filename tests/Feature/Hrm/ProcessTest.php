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
use Modules\Hrm\Models\HrmEmployeeHistory;
use Modules\Hrm\Models\HrmProcess;
use Modules\Hrm\Models\HrmProcessAsset;
use Modules\Hrm\Models\HrmProcessTask;
use Modules\Hrm\Models\HrmProcessTemplate;
use Modules\Hrm\Models\HrmRole;
use Modules\Hrm\Models\HrmRoleAssignment;
use Modules\Hrm\Models\HrmSetting;
use Tests\TestCase;

/** Modül 6 - İşe Başlama ve İşten Ayrılma: şablonlar, görevler, zimmet, tamamlama, kapsam, özellik anahtarları ve A/B izolasyonu. */
class ProcessTest extends TestCase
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
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'surecler' => true], 'features' => []]);
        }

        app(CurrentOrganization::class)->clear();

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'ik' => [$this->a, 'member', 'manager'],
            'mudur' => [$this->a, 'member', 'staff'],
            'personel' => [$this->a, 'member', 'staff'],
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => $productRole]);
        }

        $this->as('sahip')->get($this->url('/ik/surecler'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/surecler', 'firmab'))->assertOk();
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

        return HrmEmployee::create($attrs + ['employee_number' => 'S'.$n, 'first_name' => 'Ad'.$n, 'last_name' => 'Soyad'.$n]);
    }

    private function template(string $kind): HrmProcessTemplate
    {
        $this->inA();

        return HrmProcessTemplate::where('kind', $kind)->firstOrFail();
    }

    private function start(string $kind, HrmEmployee $e, array $extra = [], string $user = 'ik')
    {
        $this->inA();

        return $this->as($user)->post($this->url('/ik/surecler'), array_merge([
            'employee_id' => $e->id, 'kind' => $kind, 'process_date' => '2027-03-01', 'template_id' => $this->template($kind)->id,
        ], $extra));
    }

    private function giveRole(string $user, array $permissions, string $scope = 'department'): void
    {
        $this->inA();
        $role = HrmRole::create(['name' => 'Özel '.$user, 'scope' => $scope, 'permissions' => $permissions]);
        HrmRoleAssignment::create(['membership_id' => $this->m[$user]->id, 'hrm_role_id' => $role->id]);
    }

    public function test_hazir_sablonlar_bir_kez_olusur(): void
    {
        $this->inA();
        $this->assertSame(2, HrmProcessTemplate::count());
        $this->assertSame(5, $this->template('onboarding')->items()->count());
        $this->assertSame('Bilgisayarını hazırla', $this->template('onboarding')->items()->where('responsible', 'Bilgi İşlem')->orderBy('sort')->value('title'));

        $this->as('sahip')->get($this->url('/ik/surecler'))->assertOk();
        $this->inA();
        $this->assertSame(2, HrmProcessTemplate::count());
        $this->assertSame(10, \Modules\Hrm\Models\HrmProcessTemplateItem::count());
    }

    public function test_ise_baslama_sablondan_gorev_olusturur_ve_tamamlaninca_giris_tarihi_yazilir(): void
    {
        $this->inA();
        $e = $this->emp();

        $this->start('onboarding', $e)->assertRedirect();

        $this->inA();
        $p = HrmProcess::firstOrFail();
        $this->assertSame('open', $p->status);
        $this->assertSame(5, $p->tasks()->count());
        $this->assertSame('2027-03-04', $p->tasks()->where('title', 'Personel bilgilerini tamamla')->firstOrFail()->due_date->toDateString());   // +3 gün

        // Açık görev varken tamamlanamaz
        $this->as('ik')->post($this->url('/ik/surecler/'.$p->id.'/tamamla'))->assertSessionHasErrors('process');

        $this->inA();
        foreach ($p->tasks as $t) {
            $this->as('ik')->put($this->url('/ik/surecler/'.$p->id.'/gorevler/'.$t->id))->assertRedirect();
        }
        $this->inA();
        $this->assertSame(0, $p->tasks()->where('is_done', false)->count());
        $this->assertSame(100, $p->fresh()->load('tasks')->progress());

        $this->as('ik')->post($this->url('/ik/surecler/'.$p->id.'/tamamla'))->assertRedirect();

        $this->inA();
        $this->assertSame('done', $p->fresh()->status);
        $this->assertSame('2027-03-01', $e->fresh()->hire_date->toDateString());

        // Tamamlanan süreç değişmez
        $this->as('ik')->post($this->url('/ik/surecler/'.$p->id.'/gorevler'), ['title' => 'Geç'])->assertSessionHasErrors('process');
        $this->as('ik')->post($this->url('/ik/surecler/'.$p->id.'/iptal'))->assertSessionHasErrors('process');
    }

    public function test_gorev_ekleme_isaretleme_ve_silme(): void
    {
        $this->inA();
        $e = $this->emp();
        $this->start('onboarding', $e, ['template_id' => ''])->assertRedirect();
        $this->inA();
        $p = HrmProcess::firstOrFail();
        $this->assertSame(0, $p->tasks()->count());

        $this->as('ik')->post($this->url('/ik/surecler/'.$p->id.'/gorevler'), ['title' => 'Kart teslimi', 'responsible' => 'İdari İşler', 'due_date' => '2027-03-02'])->assertRedirect();
        $this->as('ik')->post($this->url('/ik/surecler/'.$p->id.'/gorevler'), ['title' => ''])->assertSessionHasErrors('title');

        $this->inA();
        $t = $p->tasks()->firstOrFail();
        $this->assertSame('İdari İşler', $t->responsible);

        $this->as('ik')->put($this->url('/ik/surecler/'.$p->id.'/gorevler/'.$t->id))->assertRedirect();
        $this->inA();
        $this->assertTrue($t->fresh()->is_done);
        $this->assertSame($this->u['ik']->id, (int) $t->fresh()->done_by_user_id);
        $this->as('ik')->put($this->url('/ik/surecler/'.$p->id.'/gorevler/'.$t->id))->assertRedirect();
        $this->inA();
        $this->assertFalse($t->fresh()->is_done);

        $this->as('ik')->delete($this->url('/ik/surecler/'.$p->id.'/gorevler/'.$t->id))->assertRedirect();
        $this->inA();
        $this->assertSame(0, HrmProcessTask::count());
    }

    public function test_ayrilis_zimmet_ve_neden_ister_tamamlaninca_personel_ayrildi_olur_kayit_silinmez(): void
    {
        $this->inA();
        $e = $this->emp(['hire_date' => '2020-01-01']);
        $devir = $this->emp();

        $this->start('offboarding', $e, ['reason' => '', 'handover_employee_id' => $devir->id])->assertRedirect();
        $this->inA();
        $p = HrmProcess::firstOrFail();
        $this->assertSame($devir->id, $p->handover_employee_id);

        // Ayrılışı tamamlamak personel kaydını değiştirir: İK yöneticisi yapamaz, yalnızca firma sahibi/yöneticisi
        $this->as('ik')->post($this->url('/ik/surecler/'.$p->id.'/tamamla'))->assertForbidden();
        $this->inA();

        $this->as('ik')->post($this->url('/ik/surecler/'.$p->id.'/zimmetler'), ['name' => 'Dizüstü bilgisayar'])->assertRedirect();
        $this->inA();
        foreach ($p->tasks as $t) {
            $this->as('ik')->put($this->url('/ik/surecler/'.$p->id.'/gorevler/'.$t->id));
        }

        // Teslim edilmemiş zimmet engeller
        $this->as('sahip')->post($this->url('/ik/surecler/'.$p->id.'/tamamla'))->assertSessionHasErrors('process');
        $this->inA();
        $asset = HrmProcessAsset::firstOrFail();
        $this->as('ik')->put($this->url('/ik/surecler/'.$p->id.'/zimmetler/'.$asset->id))->assertRedirect();
        $this->inA();
        $this->assertNotNull($asset->fresh()->returned_at);

        // Ayrılma nedeni yoksa engeller
        $this->as('sahip')->post($this->url('/ik/surecler/'.$p->id.'/tamamla'))->assertSessionHasErrors('process');
        $this->inA();
        $this->assertSame('active', $e->fresh()->status);

        $this->as('ik')->put($this->url('/ik/surecler/'.$p->id), ['process_date' => '2027-03-15', 'reason' => 'İstifa', 'handover_employee_id' => $devir->id, 'notes' => 'Çıkış görüşmesi yapıldı.'])->assertRedirect();
        $this->as('sahip')->post($this->url('/ik/surecler/'.$p->id.'/tamamla'), ['arsivle' => 1])->assertRedirect();

        $this->inA();
        $e = $e->fresh();
        $this->assertSame('left', $e->status);
        $this->assertSame('2027-03-15', $e->left_at->toDateString());
        $this->assertSame('İstifa', $e->leave_reason);
        $this->assertNotNull($e->archived_at);
        $this->assertTrue(HrmEmployee::whereKey($e->id)->exists());   // kayıt silinmez
        $this->assertSame(1, HrmEmployeeHistory::where('employee_id', $e->id)->where('field', 'status')->count());
        $this->assertSame('done', $p->fresh()->status);

        // Tamamlanmış ayrılış sürecinde tekrar tamamlama/değiştirme yok
        $this->as('ik')->put($this->url('/ik/surecler/'.$p->id), ['process_date' => '2027-04-01'])->assertSessionHasErrors('process');
    }

    public function test_ayni_personelin_ayni_turde_iki_acik_sureci_olmaz_ve_iptal_sonrasi_silinir(): void
    {
        $this->inA();
        $e = $this->emp();
        $this->start('onboarding', $e)->assertRedirect();
        $this->start('onboarding', $e)->assertSessionHasErrors('employee_id');
        $this->start('offboarding', $e)->assertRedirect();   // farklı tür olur

        $this->inA();
        $p = HrmProcess::where('kind', 'onboarding')->firstOrFail();

        // Açık süreç silinemez, iptalden sonra silinebilir
        $this->as('sahip')->delete($this->url('/ik/surecler/'.$p->id))->assertSessionHasErrors('process');
        $this->as('ik')->post($this->url('/ik/surecler/'.$p->id.'/iptal'))->assertRedirect();
        $this->start('onboarding', $e)->assertRedirect();   // iptal sonrası yenisi açılabilir
        $this->as('sahip')->delete($this->url('/ik/surecler/'.$p->id))->assertRedirect();

        $this->inA();
        $this->assertSame(0, HrmProcess::whereKey($p->id)->count());
        $this->assertSame(0, HrmProcessTask::where('process_id', $p->id)->count());
    }

    public function test_ozellik_kapaliyken_o_tur_baslatilamaz(): void
    {
        $this->inA();
        $e = $this->emp();
        $row = HrmSetting::first();
        $row->update(['features' => ['surecler.ayrilma' => false]]);

        $this->start('offboarding', $e)->assertSessionHasErrors('kind');
        $this->start('onboarding', $e)->assertRedirect();
    }

    public function test_kapsam_departman_muduru_kendi_departmaninin_surecini_gorur_baskasininkini_goremez(): void
    {
        $this->inA();
        $d1 = HrmDepartment::create(['name' => 'Ekip']);
        $d2 = HrmDepartment::create(['name' => 'Başka Bölüm']);
        $me = $this->emp(['department_id' => $d1->id, 'membership_id' => $this->m['mudur']->id, 'first_name' => 'Müdür', 'last_name' => 'Ben']);
        $mine = $this->emp(['department_id' => $d1->id, 'first_name' => 'Ekip', 'last_name' => 'Üyesi']);
        $other = $this->emp(['department_id' => $d2->id, 'first_name' => 'Başka', 'last_name' => 'Kişi']);
        $this->giveRole('mudur', ['surecler.view', 'surecler.update', 'personel.view']);

        $this->start('onboarding', $mine)->assertRedirect();
        $this->start('onboarding', $other)->assertRedirect();

        $this->inA();
        $p1 = HrmProcess::where('employee_id', $mine->id)->firstOrFail();
        $p2 = HrmProcess::where('employee_id', $other->id)->firstOrFail();
        $task2 = $p2->tasks()->firstOrFail();

        $this->as('mudur')->get($this->url('/ik/surecler'))->assertOk()->assertSee('Ekip Üyesi')->assertDontSee('Başka Kişi');
        $this->as('mudur')->get($this->url('/ik/surecler/'.$p1->id))->assertOk();
        $this->as('mudur')->get($this->url('/ik/surecler/'.$p2->id))->assertNotFound();
        $this->as('mudur')->put($this->url('/ik/surecler/'.$p2->id.'/gorevler/'.$task2->id))->assertNotFound();

        // Görevi işaretleyebilir (düzenleme yetkisi); süreç başlatma, tamamlama, şablonlar yalnızca İK'da
        $this->inA();
        $firstTask = $p1->tasks()->firstOrFail();
        $this->as('mudur')->put($this->url('/ik/surecler/'.$p1->id.'/gorevler/'.$firstTask->id))->assertRedirect();
        $this->as('mudur')->get($this->url('/ik/surecler/yeni'))->assertForbidden();
        $this->as('mudur')->post($this->url('/ik/surecler/'.$p1->id.'/tamamla'))->assertForbidden();
        $this->as('mudur')->get($this->url('/ik/surecler/sablonlar'))->assertForbidden();
        $this->as('mudur')->post($this->url('/ik/surecler'), ['employee_id' => $mine->id, 'kind' => 'onboarding', 'process_date' => '2027-03-01'])->assertForbidden();
    }

    public function test_personel_rolu_modulu_goremez_ve_cikis_notlari_yalniz_ikye_gorunur(): void
    {
        $this->inA();
        $e = $this->emp(['department_id' => HrmDepartment::create(['name' => 'Ekip'])->id]);
        $this->emp(['membership_id' => $this->m['personel']->id]);
        $this->start('offboarding', $e, ['reason' => 'İstifa'])->assertRedirect();
        $this->inA();
        $p = HrmProcess::firstOrFail();
        $this->as('ik')->put($this->url('/ik/surecler/'.$p->id), ['process_date' => '2027-03-01', 'reason' => 'İstifa', 'notes' => 'GIZLI-GORUSME-NOTU'])->assertRedirect();

        $this->as('personel')->get($this->url('/ik/surecler'))->assertForbidden();
        $this->as('personel')->get($this->url('/ik/surecler/'.$p->id))->assertForbidden();

        $this->as('ik')->get($this->url('/ik/surecler/'.$p->id))->assertOk()->assertSee('GIZLI-GORUSME-NOTU');

        // Görüntüleme + düzenleme yetkisi olsa da notları göremez ve kaydedemez
        $this->giveRole('mudur', ['surecler.view', 'surecler.update', 'personel.view'], 'all');
        $this->as('mudur')->get($this->url('/ik/surecler/'.$p->id))->assertOk()->assertDontSee('GIZLI-GORUSME-NOTU')->assertDontSee('Çıkış görüşmesi ve değerlendirme notları');
        $this->as('mudur')->put($this->url('/ik/surecler/'.$p->id), ['process_date' => '2027-03-01', 'notes' => 'x'])->assertForbidden();
    }

    public function test_sablon_yonetimi_ve_eski_surecler_etkilenmez(): void
    {
        $this->inA();
        $e = $this->emp();

        $this->as('ik')->post($this->url('/ik/surecler/sablonlar'), ['name' => 'Stajyer', 'kind' => 'onboarding', 'items' => "Kart ver | İdari İşler | 1\n\n  Laptop | Bilgi İşlem | x \nSadece başlık"])->assertRedirect();
        $this->as('ik')->post($this->url('/ik/surecler/sablonlar'), ['name' => 'Stajyer', 'kind' => 'onboarding', 'items' => 'a'])->assertSessionHasErrors('name');   // aynı ad
        $this->as('ik')->post($this->url('/ik/surecler/sablonlar'), ['name' => 'Boş', 'kind' => 'onboarding', 'items' => " \n \n"])->assertSessionHasErrors('items');

        $this->inA();
        $t = HrmProcessTemplate::where('name', 'Stajyer')->firstOrFail();
        $items = $t->items;
        $this->assertSame(3, $items->count());
        $this->assertSame(1, $items[0]->due_days);
        $this->assertSame('İdari İşler', $items[0]->responsible);
        $this->assertSame(0, $items[1]->due_days);          // geçersiz gün 0 olur
        $this->assertNull($items[2]->responsible);

        $this->start('onboarding', $e, ['template_id' => $t->id])->assertRedirect();
        $this->inA();
        $p = HrmProcess::firstOrFail();
        $this->assertSame(3, $p->tasks()->count());

        // Şablon değişse ya da silinse bile başlamış sürecin görevleri kalır
        $this->as('ik')->put($this->url('/ik/surecler/sablonlar/'.$t->id), ['name' => 'Stajyer v2', 'items' => 'Yeni görev'])->assertRedirect();
        $this->as('sahip')->delete($this->url('/ik/surecler/sablonlar/'.$t->id))->assertRedirect();
        $this->inA();
        $this->assertSame(3, $p->tasks()->count());
        $this->assertSame(0, HrmProcessTemplate::where('name', 'like', 'Stajyer%')->count());

        // Silme yetkisi olmayan (İK personeli rolü gibi) şablon silemez
        $this->giveRole('mudur', ['surecler.view', 'surecler.create'], 'all');
        $this->as('mudur')->delete($this->url('/ik/surecler/sablonlar/'.$this->template('onboarding')->id))->assertForbidden();
    }

    public function test_a_b_firma_izolasyonu(): void
    {
        $this->inA();
        $ea = $this->emp(['first_name' => 'Aişe', 'last_name' => 'Birinci']);
        $this->start('onboarding', $ea)->assertRedirect();
        $this->inA();
        $pa = HrmProcess::firstOrFail();
        $ta = $pa->tasks()->firstOrFail();
        $tmplA = $this->template('onboarding');

        app(CurrentOrganization::class)->clear();
        $this->inB();
        $eb = $this->emp(['first_name' => 'Bora', 'last_name' => 'İkinci']);
        $this->assertSame(0, HrmProcess::count());
        $this->assertSame(2, HrmProcessTemplate::count());   // B'nin kendi hazır şablonları

        // B sahibi A'nın sürecini, görevini ve şablonunu göremez
        $this->as('bsahip')->get($this->url('/ik/surecler', 'firmab'))->assertOk()->assertDontSee('Aişe');
        $this->as('bsahip')->get($this->url('/ik/surecler/'.$pa->id, 'firmab'))->assertNotFound();
        $this->as('bsahip')->put($this->url('/ik/surecler/'.$pa->id.'/gorevler/'.$ta->id, 'firmab'))->assertNotFound();
        $this->as('bsahip')->post($this->url('/ik/surecler/'.$pa->id.'/tamamla', 'firmab'))->assertNotFound();
        $this->as('bsahip')->put($this->url('/ik/surecler/sablonlar/'.$tmplA->id, 'firmab'), ['name' => 'Ele geçirme', 'items' => 'x'])->assertNotFound();

        // B, A'nın personeli için süreç başlatamaz; A'nın şablonunu kullanamaz
        $this->as('bsahip')->post($this->url('/ik/surecler', 'firmab'), ['employee_id' => $ea->id, 'kind' => 'onboarding', 'process_date' => '2027-03-01'])->assertSessionHasErrors('employee_id');
        $this->as('bsahip')->post($this->url('/ik/surecler', 'firmab'), ['employee_id' => $eb->id, 'kind' => 'onboarding', 'process_date' => '2027-03-01', 'template_id' => $tmplA->id])->assertSessionHasErrors('template_id');

        $this->inA();
        $this->assertSame(1, HrmProcess::count());
        $this->assertFalse($pa->fresh()->tasks()->where('is_done', true)->exists());
        $this->assertSame(2, HrmProcessTemplate::count());
    }
}
