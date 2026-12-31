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
use Illuminate\Support\Facades\Notification;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectActivity;
use Modules\Projects\Models\ProjectAutomation;
use Modules\Projects\Models\ProjectBoard;
use Modules\Projects\Models\ProjectColumn;
use Modules\Projects\Models\ProjectMember;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Notifications\ProjectsNotification;
use Tests\TestCase;

/** Otomasyon kuralları: yetki, doğrulama, olaylar, eylemler, döngü koruması ve firma izolasyonu. */
class ProjectsAutomationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];
    private Project $project;
    private ProjectTask $task;
    private ProjectColumn $todo;
    private ProjectColumn $done;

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

        foreach (['yonetici' => [$this->a, 'member', 'manager'], 'uye' => [$this->a, 'member', 'staff'], 'bsahip' => [$this->b, 'owner', 'manager']] as $key => [$org, $role, $pr]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'projects', 'role' => $pr]);
        }

        $this->as('yonetici')->post($this->url('/projeler/p'), ['name' => 'Web', 'status' => 'active', 'priority' => 'normal', 'color' => '#2F2A6B'])->assertRedirect();
        $this->inA();
        $this->project = Project::where('name', 'Web')->firstOrFail();
        ProjectMember::create(['project_id' => $this->project->id, 'membership_id' => $this->m['uye']->id, 'role' => 'member']);
        $board = ProjectBoard::where('project_id', $this->project->id)->firstOrFail();
        $this->todo = $board->columns()->orderBy('position')->first();
        $this->done = $board->columns()->where('is_done', true)->firstOrFail();
        $this->task = ProjectTask::create(['project_id' => $this->project->id, 'board_id' => $board->id, 'column_id' => $this->todo->id, 'title' => 'Logo', 'priority' => 'normal', 'position' => 1]);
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

    private function rule(array $attrs): ProjectAutomation
    {
        $this->inA();

        return ProjectAutomation::create($attrs + ['project_id' => $this->project->id, 'name' => 'Kural', 'trigger' => 'done', 'action' => 'notify_manager', 'is_active' => true]);
    }

    private function moveTo(ProjectColumn $col, string $as = 'uye')
    {
        return $this->as($as)->postJson($this->url('/projeler/gorev/'.$this->task->id.'/tasi'), ['column_id' => $col->id])->assertOk();
    }

    public function test_yalnizca_proje_yoneticisi_kural_yonetir(): void
    {
        $this->as('uye')->get($this->url('/projeler/p/'.$this->project->id.'/otomasyon'))->assertForbidden();
        $this->as('uye')->post($this->url('/projeler/p/'.$this->project->id.'/otomasyon'), ['name' => 'x', 'trigger' => 'done', 'action' => 'notify_manager'])->assertForbidden();
        $this->as('yonetici')->get($this->url('/projeler/p/'.$this->project->id.'/otomasyon'))->assertOk()->assertSee('Yeni kural');
    }

    public function test_kural_eklenir_ve_dogrulanir(): void
    {
        $base = $this->url('/projeler/p/'.$this->project->id.'/otomasyon');
        $this->as('yonetici')->post($base, ['name' => 'Bitince haber ver', 'trigger' => 'done', 'action' => 'notify_manager'])->assertRedirect();
        $this->inA();
        $this->assertSame(1, ProjectAutomation::count());

        // sütun seçilmeden "taşınınca" kuralı olmaz
        $this->as('yonetici')->post($base, ['name' => 'a', 'trigger' => 'moved', 'action' => 'notify_manager'])->assertSessionHasErrors('trigger_column');
        // başka projenin sütunu kabul edilmez
        $this->as('yonetici')->post($base, ['name' => 'a', 'trigger' => 'moved', 'trigger_column' => 999999, 'action' => 'notify_manager'])->assertSessionHasErrors('trigger_column');
        // projede olmayan üye kabul edilmez
        $this->as('yonetici')->post($base, ['name' => 'a', 'trigger' => 'done', 'action' => 'assign', 'action_member' => $this->m['bsahip']->id])->assertSessionHasErrors('action_member');
        $this->as('yonetici')->post($base, ['name' => 'a', 'trigger' => 'done', 'action' => 'add_label'])->assertSessionHasErrors('action_label');
        $this->as('yonetici')->post($base, ['name' => 'a', 'trigger' => 'saçma', 'action' => 'notify_manager'])->assertSessionHasErrors('trigger');
        $this->inA();
        $this->assertSame(1, ProjectAutomation::count());
    }

    public function test_tamamlaninca_proje_yoneticisine_bildirim_gider_ve_gecmise_yazilir(): void
    {
        Notification::fake();
        $this->rule(['name' => 'Bitince haber ver', 'trigger' => 'done', 'action' => 'notify_manager']);

        $this->moveTo($this->done);

        Notification::assertSentTo($this->u['yonetici'], ProjectsNotification::class, fn ($n) => $n->title() === 'Otomasyon: Bitince haber ver');
        Notification::assertNotSentTo($this->u['uye'], ProjectsNotification::class);
        $this->inA();
        $this->assertTrue(ProjectActivity::where('task_id', $this->task->id)->where('event', 'automation.ran')->exists());
    }

    public function test_sutuna_tasininca_oncelik_atama_ve_etiket_eylemleri(): void
    {
        Notification::fake();
        $this->rule(['name' => 'Acil yap', 'trigger' => 'moved', 'trigger_value' => (string) $this->done->id, 'action' => 'set_priority', 'action_value' => 'urgent']);
        $this->rule(['name' => 'Üyeye ata', 'trigger' => 'moved', 'trigger_value' => (string) $this->done->id, 'action' => 'assign', 'action_value' => (string) $this->m['uye']->id]);
        $this->rule(['name' => 'Etiketle', 'trigger' => 'moved', 'trigger_value' => (string) $this->done->id, 'action' => 'add_label', 'action_value' => 'kontrol']);

        $this->moveTo($this->done, 'yonetici');

        $this->inA();
        $t = $this->task->fresh();
        $this->assertSame('urgent', $t->priority);
        $this->assertSame($this->m['uye']->id, $t->assignee_membership_id);
        $this->assertSame(['kontrol'], $t->labels);
        Notification::assertSentTo($this->u['uye'], ProjectsNotification::class, fn ($n) => $n->title() === 'Size bir görev atandı');
    }

    public function test_baska_sutuna_tasinirsa_kural_calismaz_ve_kapali_kural_calismaz(): void
    {
        Notification::fake();
        $other = ProjectColumn::where('board_id', $this->todo->board_id)->where('is_done', false)->where('id', '!=', $this->todo->id)->firstOrFail();
        $this->rule(['name' => 'Yalnız bitende', 'trigger' => 'moved', 'trigger_value' => (string) $this->done->id, 'action' => 'notify_manager']);
        $this->moveTo($other);
        Notification::assertNothingSent();

        $this->inA();
        ProjectAutomation::query()->update(['is_active' => false]);
        $this->moveTo($this->done);
        Notification::assertNothingSent();
    }

    public function test_kural_baska_kurali_tetiklemez_dongu_olmaz(): void
    {
        $this->rule(['name' => 'A', 'trigger' => 'done', 'action' => 'set_priority', 'action_value' => 'urgent']);
        $this->rule(['name' => 'B', 'trigger' => 'priority', 'trigger_value' => 'urgent', 'action' => 'add_label', 'action_value' => 'dongu']);

        $this->moveTo($this->done);

        $this->inA();
        $t = $this->task->fresh();
        $this->assertSame('urgent', $t->priority);
        $this->assertEmpty($t->labels ?? []);
    }

    public function test_panelden_oncelik_degisince_oncelik_kurali_calisir(): void
    {
        $this->rule(['name' => 'Acilda etiketle', 'trigger' => 'priority', 'trigger_value' => 'urgent', 'action' => 'add_label', 'action_value' => 'acil']);

        $this->as('yonetici')->put($this->url('/projeler/gorev/'.$this->task->id), ['title' => 'Logo', 'priority' => 'urgent'])->assertRedirect();

        $this->inA();
        $this->assertSame(['acil'], $this->task->fresh()->labels);
    }

    public function test_kural_acilip_kapatilir_silinir_ve_baska_firma_dokunamaz(): void
    {
        $r = $this->rule(['name' => 'K']);
        $base = $this->url('/projeler/p/'.$this->project->id.'/otomasyon/'.$r->id);

        $this->as('bsahip')->post($this->url('/projeler/p/'.$this->project->id.'/otomasyon/'.$r->id.'/degistir', 'firmab'))->assertNotFound();
        $this->as('bsahip')->delete($this->url('/projeler/p/'.$this->project->id.'/otomasyon/'.$r->id, 'firmab'))->assertNotFound();

        $this->as('yonetici')->post($base.'/degistir')->assertRedirect();
        $this->inA();
        $this->assertFalse($r->fresh()->is_active);
        $this->as('uye')->delete($base)->assertForbidden();
        $this->as('yonetici')->delete($base)->assertRedirect();
        $this->inA();
        $this->assertSame(0, ProjectAutomation::count());
    }

    public function test_proje_sayfasinda_otomasyon_baglantisi_yalnizca_yoneticide_gorunur(): void
    {
        $this->as('yonetici')->get($this->url('/projeler/p/'.$this->project->id))->assertOk()->assertSee('/otomasyon');
        $this->as('uye')->get($this->url('/projeler/p/'.$this->project->id))->assertOk()->assertDontSee('/otomasyon');
    }
}
