<?php

namespace Tests\Feature\Projects;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectActivity;
use Modules\Projects\Models\ProjectBoard;
use Modules\Projects\Models\ProjectColumn;
use Modules\Projects\Models\ProjectComment;
use Modules\Projects\Models\ProjectMember;
use Modules\Projects\Models\ProjectSubtask;
use Modules\Projects\Models\ProjectTask;
use Tests\TestCase;

/** Projects çekirdeği: proje, üyelik yetkisi, pano, sütun, görev, alt görev, yorum ve A/B firma izolasyonu. */
class ProjectsCoreTest extends TestCase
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
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'projects', 'starts_at' => now()->subDay()->toDateString()]);
        }
        app(CurrentOrganization::class)->clear();

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'yonetici' => [$this->a, 'member', 'manager'],
            'uye' => [$this->a, 'member', 'staff'],
            'gorur' => [$this->a, 'member', 'viewer'],
            'disarida' => [$this->a, 'member', 'staff'],
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'projects', 'role' => $productRole]);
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
        app(CurrentOrganization::class)->clear();
        app(CurrentOrganization::class)->set($this->a);
    }

    /** Firma A'da yönetici kullanıcısı proje yöneticisi olan bir proje + üye + görüntüleyici kurar. */
    private function makeProject(): Project
    {
        $this->as('yonetici')->post($this->url('/projeler/p'), [
            'name' => 'Web Sitesi', 'status' => 'active', 'priority' => 'high', 'color' => '#2F2A6B',
        ])->assertRedirect();
        $this->inA();
        $project = Project::where('name', 'Web Sitesi')->firstOrFail();
        ProjectMember::create(['project_id' => $project->id, 'membership_id' => $this->m['uye']->id, 'role' => 'member']);
        ProjectMember::create(['project_id' => $project->id, 'membership_id' => $this->m['gorur']->id, 'role' => 'viewer']);

        return $project;
    }

    public function test_proje_olusur_varsayilan_pano_ve_sutunlar_gelir(): void
    {
        $project = $this->makeProject();

        $this->assertSame($this->m['yonetici']->id, $project->manager_membership_id);
        $board = ProjectBoard::where('project_id', $project->id)->firstOrFail();
        $this->assertTrue($board->is_default);
        $this->assertSame(['Yapılacak', 'Devam Ediyor', 'İncelemede', 'Tamamlandı'], $board->columns()->pluck('name')->all());
        $this->assertTrue(ProjectColumn::where('board_id', $board->id)->where('name', 'Tamamlandı')->value('is_done'));
        $this->assertTrue(ProjectActivity::where('project_id', $project->id)->where('event', 'project.created')->exists());
    }

    public function test_projeye_uye_olmayan_kullanici_projeyi_goremez_ama_sahip_gorur(): void
    {
        $project = $this->makeProject();

        $this->as('disarida')->get($this->url('/projeler/p/'.$project->id))->assertNotFound();
        $this->as('disarida')->get($this->url('/projeler/p'))->assertOk()->assertDontSee('Web Sitesi');
        $this->as('uye')->get($this->url('/projeler/p'))->assertOk()->assertSee('Web Sitesi');
        $this->as('sahip')->get($this->url('/projeler/p/'.$project->id))->assertOk()->assertSee('Web Sitesi');
    }

    public function test_gorur_ve_uye_proje_ayarini_degistiremez(): void
    {
        $project = $this->makeProject();
        $payload = ['name' => 'Yeni Ad', 'status' => 'active', 'priority' => 'normal', 'color' => '#2F2A6B'];

        $this->as('uye')->put($this->url('/projeler/p/'.$project->id), $payload)->assertForbidden();
        $this->as('gorur')->put($this->url('/projeler/p/'.$project->id), $payload)->assertForbidden();
        $this->as('uye')->delete($this->url('/projeler/p/'.$project->id))->assertForbidden();
        $this->as('yonetici')->put($this->url('/projeler/p/'.$project->id), $payload)->assertRedirect();
        $this->inA();
        $this->assertSame('Yeni Ad', $project->fresh()->name);
    }

    public function test_gorur_proje_olusturamaz_ve_gorev_ekleyemez(): void
    {
        $this->as('gorur')->post($this->url('/projeler/p'), ['name' => 'X', 'status' => 'active', 'priority' => 'low', 'color' => '#2F2A6B'])->assertForbidden();

        $project = $this->makeProject();
        $this->inA();
        $board = ProjectBoard::where('project_id', $project->id)->first();
        $col = $board->columns()->first();
        $this->as('gorur')->post($this->url('/projeler/pano/'.$board->id.'/gorev'), ['title' => 'Deneme', 'column_id' => $col->id])->assertForbidden();
        $this->as('uye')->post($this->url('/projeler/pano/'.$board->id.'/gorev'), ['title' => 'Deneme', 'column_id' => $col->id])->assertRedirect();
        $this->inA();
        $this->assertSame(1, ProjectTask::where('project_id', $project->id)->count());
    }

    public function test_gorev_tasinir_tamamlandi_sutunu_gorevi_bitirir_ve_gecmis_yazilir(): void
    {
        $project = $this->makeProject();
        $board = ProjectBoard::where('project_id', $project->id)->first();
        $todo = $board->columns()->where('name', 'Yapılacak')->first();
        $done = $board->columns()->where('is_done', true)->first();
        $task = ProjectTask::create(['project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $todo->id, 'title' => 'İş', 'priority' => 'normal', 'position' => 1]);

        $this->as('uye')->postJson($this->url('/projeler/gorev/'.$task->id.'/tasi'), ['column_id' => $done->id])->assertOk()->assertJson(['ok' => true]);
        $this->inA();
        $task->refresh();
        $this->assertSame($done->id, $task->column_id);
        $this->assertNotNull($task->completed_at);

        $this->as('uye')->postJson($this->url('/projeler/gorev/'.$task->id.'/tasi'), ['column_id' => $todo->id])->assertOk();
        $this->inA();
        $this->assertNull($task->fresh()->completed_at);
        $this->assertTrue(ProjectActivity::where('task_id', $task->id)->where('event', 'task.moved')->exists());
    }

    public function test_sutun_sinirina_ulasinca_tasima_reddedilir(): void
    {
        $project = $this->makeProject();
        $board = ProjectBoard::where('project_id', $project->id)->first();
        $todo = $board->columns()->where('name', 'Yapılacak')->first();
        $doing = $board->columns()->where('name', 'Devam Ediyor')->first();
        $doing->update(['wip_limit' => 1]);
        $a = ProjectTask::create(['project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $doing->id, 'title' => 'A', 'priority' => 'normal', 'position' => 1]);
        $b = ProjectTask::create(['project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $todo->id, 'title' => 'B', 'priority' => 'normal', 'position' => 1]);

        $this->as('uye')->postJson($this->url('/projeler/gorev/'.$b->id.'/tasi'), ['column_id' => $doing->id])->assertStatus(422);
        $this->inA();
        $this->assertSame($todo->id, $b->fresh()->column_id);
    }

    public function test_sirali_tasima_gorevi_hedefin_onune_koyar(): void
    {
        $project = $this->makeProject();
        $board = ProjectBoard::where('project_id', $project->id)->first();
        $todo = $board->columns()->first();
        $t = [];
        foreach (['A', 'B', 'C'] as $i => $title) {
            $t[$title] = ProjectTask::create(['project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $todo->id, 'title' => $title, 'priority' => 'normal', 'position' => $i + 1]);
        }

        $this->as('uye')->postJson($this->url('/projeler/gorev/'.$t['C']->id.'/tasi'), ['column_id' => $todo->id, 'before_id' => $t['A']->id])->assertOk();
        $this->inA();
        $this->assertSame(['C', 'A', 'B'], ProjectTask::where('column_id', $todo->id)->orderBy('position')->pluck('title')->all());
    }

    public function test_sutun_silinince_gorevler_hedef_sutuna_tasinir_kaybolmaz(): void
    {
        $project = $this->makeProject();
        $board = ProjectBoard::where('project_id', $project->id)->first();
        $todo = $board->columns()->where('name', 'Yapılacak')->first();
        $review = $board->columns()->where('name', 'İncelemede')->first();
        ProjectTask::create(['project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $review->id, 'title' => 'İncele', 'priority' => 'normal', 'position' => 1]);

        $this->as('yonetici')->delete($this->url('/projeler/sutun/'.$review->id))->assertStatus(302);   // hedef seçilmedi → doğrulama hatası
        $this->inA();
        $this->assertNotNull(ProjectColumn::find($review->id));

        $this->as('yonetici')->delete($this->url('/projeler/sutun/'.$review->id), ['move_to' => $todo->id])->assertRedirect();
        $this->inA();
        $this->assertNull(ProjectColumn::find($review->id));
        $this->assertSame($todo->id, ProjectTask::where('title', 'İncele')->value('column_id'));
    }

    public function test_alt_gorev_ilerleme_ve_yorum(): void
    {
        $project = $this->makeProject();
        $board = ProjectBoard::where('project_id', $project->id)->first();
        $task = ProjectTask::create(['project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $board->columns()->first()->id, 'title' => 'İş', 'priority' => 'normal', 'position' => 1]);

        $this->as('uye')->post($this->url('/projeler/gorev/'.$task->id.'/alt-gorev'), ['title' => 'Bir'])->assertRedirect();
        $this->as('uye')->post($this->url('/projeler/gorev/'.$task->id.'/alt-gorev'), ['title' => 'İki'])->assertRedirect();
        $this->inA();
        $sub = ProjectSubtask::where('task_id', $task->id)->orderBy('id')->first();
        $this->as('uye')->post($this->url('/projeler/alt-gorev/'.$sub->id.'/degistir'))->assertRedirect();
        $this->inA();
        $this->assertSame(50, $task->fresh()->progress());

        $this->as('uye')->post($this->url('/projeler/gorev/'.$task->id.'/yorum'), ['body' => 'Merhaba'])->assertRedirect();
        $this->inA();
        $comment = ProjectComment::where('task_id', $task->id)->firstOrFail();
        // Başkasının yorumunu üye silemez, kendi yorumunu silebilir
        $this->as('gorur')->delete($this->url('/projeler/yorum/'.$comment->id))->assertForbidden();
        $this->as('uye')->delete($this->url('/projeler/yorum/'.$comment->id))->assertRedirect();
    }

    public function test_gorev_paneli_ajax_ile_acilir_sorumlu_proje_uyesi_olmali(): void
    {
        $project = $this->makeProject();
        $board = ProjectBoard::where('project_id', $project->id)->first();
        $col = $board->columns()->first();
        $task = ProjectTask::create(['project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $col->id, 'title' => 'Panel işi', 'priority' => 'normal', 'position' => 1]);

        $this->as('uye')->get($this->url('/projeler/gorev/'.$task->id), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Panel işi')->assertSee('Alt Görevler');
        $this->as('uye')->get($this->url('/projeler/gorev/'.$task->id))->assertRedirect();

        $payload = ['title' => 'Panel işi', 'priority' => 'normal', 'column_id' => $col->id];
        $this->as('uye')->put($this->url('/projeler/gorev/'.$task->id), $payload + ['assignee_membership_id' => $this->m['disarida']->id])->assertStatus(422);
        $this->as('uye')->put($this->url('/projeler/gorev/'.$task->id), $payload + ['assignee_membership_id' => $this->m['uye']->id])->assertRedirect();
        $this->inA();
        $this->assertSame($this->m['uye']->id, $task->fresh()->assignee_membership_id);
    }

    public function test_son_proje_yoneticisi_cikarilamaz(): void
    {
        $project = $this->makeProject();
        $row = ProjectMember::where('project_id', $project->id)->where('role', 'manager')->firstOrFail();

        $this->as('yonetici')->delete($this->url('/projeler/p/'.$project->id.'/uyeler/'.$row->id))->assertStatus(422);
        $this->as('yonetici')->put($this->url('/projeler/p/'.$project->id.'/uyeler/'.$row->id), ['role' => 'member'])->assertStatus(422);
    }

    public function test_firma_izolasyonu_b_firmasi_a_nin_kayitlarini_goremez(): void
    {
        $project = $this->makeProject();
        $board = ProjectBoard::where('project_id', $project->id)->first();
        $task = ProjectTask::create(['project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $board->columns()->first()->id, 'title' => 'Gizli', 'priority' => 'normal', 'position' => 1]);

        $this->as('bsahip')->get($this->url('/projeler/p/'.$project->id, 'firmab'))->assertNotFound();
        $this->as('bsahip')->get($this->url('/projeler/p/'.$project->id.'/pano/'.$board->id, 'firmab'))->assertNotFound();
        $this->as('bsahip')->get($this->url('/projeler/gorev/'.$task->id, 'firmab'), ['X-Requested-With' => 'XMLHttpRequest'])->assertNotFound();
        $this->as('bsahip')->postJson($this->url('/projeler/gorev/'.$task->id.'/tasi', 'firmab'), ['column_id' => 1])->assertNotFound();
        $this->as('bsahip')->get($this->url('/projeler/p', 'firmab'))->assertOk()->assertDontSee('Web Sitesi');

        app(CurrentOrganization::class)->clear();
        app(CurrentOrganization::class)->set($this->b);
        $this->assertSame(0, Project::count());
        $this->assertSame(0, ProjectTask::count());
    }

    public function test_proje_arsivlenir_geri_alinir_ve_silinir(): void
    {
        $project = $this->makeProject();

        $this->as('yonetici')->post($this->url('/projeler/p/'.$project->id.'/arsivle'))->assertRedirect();
        $this->as('yonetici')->get($this->url('/projeler/p'))->assertDontSee('Web Sitesi');
        $this->as('yonetici')->get($this->url('/projeler/p?arsiv=1'))->assertSee('Web Sitesi');
        $this->as('yonetici')->post($this->url('/projeler/p/'.$project->id.'/geri-al'))->assertRedirect();
        $this->as('yonetici')->delete($this->url('/projeler/p/'.$project->id))->assertRedirect();
        $this->inA();
        $this->assertNull(Project::find($project->id));
        $this->assertSame(0, ProjectBoard::where('project_id', $project->id)->count());
    }

    // ── Yetki: proje ayarları yalnızca panel Yöneticisinde ──

    public function test_proje_yoneticisi_rolundeki_kullanici_hesabi_proje_ayarini_yonetemez(): void
    {
        $project = $this->makeProject();
        ProjectMember::where('project_id', $project->id)->where('membership_id', $this->m['uye']->id)->update(['role' => 'manager']);
        $this->inA();
        $board = ProjectBoard::where('project_id', $project->id)->firstOrFail();
        $col = $board->columns()->first();
        $base = '/projeler/p/'.$project->id;
        $payload = ['name' => 'Yeni Ad', 'status' => 'active', 'color' => '#2F2A6B'];

        $this->as('uye')->get($this->url($base.'/duzenle'))->assertForbidden();
        $this->as('uye')->put($this->url($base), $payload)->assertForbidden();
        $this->as('uye')->post($this->url($base.'/arsivle'))->assertForbidden();
        $this->as('uye')->delete($this->url($base))->assertForbidden();
        $this->as('uye')->post($this->url($base.'/uyeler'), ['membership_id' => $this->m['disarida']->id, 'role' => 'member'])->assertForbidden();
        $this->as('uye')->put($this->url('/projeler/sutun/'.$col->id), ['name' => 'Hack'])->assertForbidden();
        $this->as('uye')->post($this->url('/projeler/pano/'.$board->id.'/sutun'), ['name' => 'Yeni'])->assertForbidden();
        $this->as('uye')->get($this->url($base.'/otomasyon'))->assertForbidden();

        // Kullanıcı hesabı görevlerle çalışabilir
        $this->as('uye')->post($this->url('/projeler/pano/'.$board->id.'/gorev'), ['title' => 'Benim görevim', 'column_id' => $col->id])->assertRedirect();

        // Proje sayfasında yönetim butonları görünmez, panel yöneticisinde görünür
        $this->as('uye')->get($this->url($base))->assertOk()->assertDontSee('/duzenle')->assertDontSee('/otomasyon')->assertDontSee('Arşivle');
        $this->as('yonetici')->get($this->url($base))->assertOk()->assertSee('/duzenle')->assertSee('/otomasyon')->assertSee('Arşivle');

        // Pano: sütunu gizleme herkese açık; sütun yönetimi (yeni görev, ad, silme) yalnızca panel yöneticisinde; pano ayarları kutusu yok
        $this->as('uye')->get($this->url($base.'/pano/'.$board->id))->assertOk()->assertDontSee('Sütuna yeni görev ekle')->assertDontSee('Sütunu Sil')->assertDontSee('Pano Ayarları');
        $this->as('yonetici')->get($this->url($base.'/pano/'.$board->id))->assertOk()->assertSee('Sütun ayarları')->assertSee('Sütuna yeni görev ekle')->assertDontSee('Pano Ayarları');
    }

    public function test_proje_bilgisi_sade_duzenle_sayfasinda_panolar_sutunlar_ekip_ve_silme_var(): void
    {
        $project = $this->makeProject();
        $base = '/projeler/p/'.$project->id;

        $show = $this->as('yonetici')->get($this->url($base))->assertOk();
        foreach (['Son Hareketler', 'Tamamlanma'] as $t) {
            $show->assertSee($t);
        }
        foreach (['Projeyi Sil', 'Pano Ekle', 'Öncelik', '>Ekip<'] as $t) {
            $show->assertDontSee($t, false);
        }

        $edit = $this->as('yonetici')->get($this->url($base.'/duzenle'))->assertOk();
        foreach (['Panolar', 'Sütunlar', 'Ekip', 'Projeyi Sil', 'Sütun Ekle', 'Yapılacak', 'Vazgeç'] as $t) {
            $edit->assertSee($t);
        }
        $edit->assertDontSee('Öncelik');
    }

    public function test_sutun_adi_kaydedilince_tamamlandi_isareti_korunur(): void
    {
        $project = $this->makeProject();
        $this->inA();
        $done = ProjectColumn::whereIn('board_id', ProjectBoard::where('project_id', $project->id)->pluck('id'))->where('is_done', true)->firstOrFail();

        $this->as('yonetici')->put($this->url('/projeler/sutun/'.$done->id), ['name' => 'Bitenler', 'wip_limit' => ''])->assertRedirect();
        $this->inA();
        $this->assertTrue($done->fresh()->is_done);
        $this->assertSame('Bitenler', $done->fresh()->name);
    }

    public function test_yeni_gorev_yan_paneli_ajax_ile_acilir_ve_gorev_olusturur(): void
    {
        $project = $this->makeProject();
        $this->inA();
        $board = ProjectBoard::where('project_id', $project->id)->firstOrFail();
        $cols = $board->columns()->get();
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->as('uye')->withHeaders($ajax)->get($this->url('/projeler/pano/'.$board->id.'/yeni-gorev?sutun='.$cols[1]->id))
            ->assertOk()->assertSee('Görevi Oluştur')->assertSee('Yeni görev');

        $this->as('gorur')->withHeaders($ajax)->get($this->url('/projeler/pano/'.$board->id.'/yeni-gorev'))->assertForbidden();

        $this->as('uye')->withHeaders($ajax)->post($this->url('/projeler/pano/'.$board->id.'/gorev'), [
            'title' => 'Yan kartta açılan', 'description' => 'Açıklama', 'column_id' => $cols[1]->id, 'priority' => 'high',
            'assignee_membership_id' => $this->m['uye']->id, 'due_date' => '2027-01-15',
        ])->assertOk()->assertSee('Yan kartta açılan');

        $this->inA();
        $task = ProjectTask::where('title', 'Yan kartta açılan')->firstOrFail();
        $this->assertSame($cols[1]->id, $task->column_id);
        $this->assertSame('high', $task->priority);
        $this->assertSame($this->m['uye']->id, $task->assignee_membership_id);

        // Proje üyesi olmayan sorumlu atanamaz
        $this->as('uye')->withHeaders($ajax)->post($this->url('/projeler/pano/'.$board->id.'/gorev'), [
            'title' => 'Olmaz', 'column_id' => $cols[0]->id, 'assignee_membership_id' => $this->m['disarida']->id,
        ])->assertStatus(422);
    }

    public function test_gorev_panelinde_tahmini_sure_yok_ve_panoda_ustu_cizili_gorev_yok(): void
    {
        $project = $this->makeProject();
        $this->inA();
        $board = ProjectBoard::where('project_id', $project->id)->firstOrFail();
        $col = $board->columns()->first();
        $task = ProjectTask::create([
            'project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $col->id, 'title' => 'Eski kapalı görev',
            'priority' => 'normal', 'position' => 1, 'completed_at' => now(),
        ]);

        $this->as('yonetici')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($this->url('/projeler/gorev/'.$task->id))
            ->assertOk()->assertDontSee('Tahmini süre')->assertDontSee('estimate_hours');
        $this->as('yonetici')->get($this->url('/projeler/p/'.$project->id.'/pano/'.$board->id))->assertOk()->assertSee('Eski kapalı görev')->assertDontSee('line-through');
    }

    public function test_proje_kartina_tiklayinca_dogrudan_pano_acilir(): void
    {
        $project = $this->makeProject();
        $this->inA();
        $board = ProjectBoard::where('project_id', $project->id)->firstOrFail();

        $this->as('yonetici')->get($this->url('/projeler/p'))->assertOk()->assertSee('/projeler/p/'.$project->id.'/ac', false);
        $this->as('yonetici')->get($this->url('/projeler/p/'.$project->id.'/ac'))->assertRedirect($this->url('/projeler/p/'.$project->id.'/pano/'.$board->id));
        $this->as('disarida')->get($this->url('/projeler/p/'.$project->id.'/ac'))->assertNotFound();

        $board->delete();
        $this->as('yonetici')->get($this->url('/projeler/p/'.$project->id.'/ac'))->assertRedirect($this->url('/projeler/p/'.$project->id));
    }

    public function test_hareketler_turkiye_saatiyle_gorunur(): void
    {
        $project = $this->makeProject();
        $this->inA();
        ProjectActivity::where('project_id', $project->id)->update(['created_at' => '2027-01-01 10:00:00']);

        $this->as('yonetici')->get($this->url('/projeler/p/'.$project->id))->assertOk()->assertSee('01.01.2027 13:00')->assertDontSee('01.01.2027 10:00');
    }

    public function test_gorev_kartinda_profil_resmi_varsa_foto_yoksa_bas_harfler_gorunur(): void
    {
        $project = $this->makeProject();
        $this->inA();
        $board = ProjectBoard::where('project_id', $project->id)->firstOrFail();
        $col = $board->columns()->first();
        ProjectTask::create([
            'project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $col->id, 'title' => 'Atanmış görev',
            'priority' => 'normal', 'position' => 1, 'assignee_membership_id' => $this->m['uye']->id,
        ]);
        $user = $this->m['uye']->user;
        $url = $this->url('/projeler/p/'.$project->id.'/pano/'.$board->id);

        $this->as('yonetici')->get($url)->assertOk()->assertDontSee('/profil-resmi/'.$user->id, false)->assertSee('class="kb-av"', false);

        $user->forceFill(['avatar_path' => 'avatars/ornek.png'])->save();
        $this->as('yonetici')->get($url)->assertOk()->assertSee('/profil-resmi/'.$user->id, false)->assertSee('<img src=', false);
    }

    public function test_gorev_paneli_boyutu_tarayicida_saklanmaz(): void
    {
        $project = $this->makeProject();
        $this->inA();
        $board = ProjectBoard::where('project_id', $project->id)->firstOrFail();

        $this->as('yonetici')->get($this->url('/projeler/p/'.$project->id.'/pano/'.$board->id))->assertOk()->assertDontSee('pjPanelWide', false);
    }

    public function test_yorumu_yalnizca_yazari_duzenler_ve_panelde_duzenle_dugmesi_vardir(): void
    {
        $project = $this->makeProject();
        $this->inA();
        $board = ProjectBoard::where('project_id', $project->id)->firstOrFail();
        $task = ProjectTask::create(['project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $board->columns()->first()->id, 'title' => 'Yorumlu', 'priority' => 'normal', 'position' => 1]);
        $this->as('uye')->post($this->url('/projeler/gorev/'.$task->id.'/yorum'), ['body' => 'İlk söz'])->assertRedirect();
        $this->inA();
        $comment = ProjectComment::where('task_id', $task->id)->firstOrFail();
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->as('uye')->withHeaders($ajax)->get($this->url('/projeler/gorev/'.$task->id))->assertOk()->assertSee('Düzenle')->assertSee('projeler/yorum/'.$comment->id, false);
        $this->as('yonetici')->withHeaders($ajax)->get($this->url('/projeler/gorev/'.$task->id))->assertOk()->assertDontSee('data-edit', false);

        $this->as('yonetici')->put($this->url('/projeler/yorum/'.$comment->id), ['body' => 'Başkası'])->assertForbidden();
        $this->as('gorur')->put($this->url('/projeler/yorum/'.$comment->id), ['body' => 'Görüntüleyici'])->assertForbidden();
        $this->as('uye')->put($this->url('/projeler/yorum/'.$comment->id), ['body' => ''])->assertSessionHasErrors('body');
        // withHeaders kalıcıdır: istek ajax sayılır ve panel döner
        $this->as('uye')->put($this->url('/projeler/yorum/'.$comment->id), ['body' => 'Düzeltilmiş söz'])->assertOk();
        $this->inA();
        $this->assertSame('Düzeltilmiş söz', $comment->fresh()->body);
    }

    public function test_pano_ayarlari_kutusu_yok_sutun_menusu_herkese_gizle_sunar(): void
    {
        $project = $this->makeProject();
        $this->inA();
        $board = ProjectBoard::where('project_id', $project->id)->firstOrFail();
        $url = $this->url('/projeler/p/'.$project->id.'/pano/'.$board->id);

        $this->as('yonetici')->get($url)->assertOk()->assertDontSee('Pano Ayarları')->assertSee('data-colhide', false)->assertSee('Sütuna yeni görev ekle');
        $this->as('uye')->get($url)->assertOk()->assertSee('data-colhide', false)->assertDontSee('Sütuna yeni görev ekle')->assertDontSee('Sütunu Sil');
        $this->as('gorur')->get($url)->assertOk()->assertSee('data-colhide', false);
    }
}
