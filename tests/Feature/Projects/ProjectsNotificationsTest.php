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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectBoard;
use Modules\Projects\Models\ProjectMember;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Models\ProjectUserPreference;
use Modules\Projects\Notifications\ProjectsNotification;
use Tests\TestCase;

/** Projects bildirimleri: atama, yorum, projeye ekleme, teslim hatırlatması, tercihler ve firma izolasyonu. */
class ProjectsNotificationsTest extends TestCase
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

        foreach (['yonetici' => [$this->a, 'member', 'manager'], 'uye' => [$this->a, 'member', 'staff'], 'bsahip' => [$this->b, 'owner', 'manager']] as $key => [$org, $role, $pr]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'projects', 'role' => $pr]);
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

    /** Yönetici proje yöneticisi; üye proje üyesi. Bir görev döner. */
    private function makeTask(array $attrs = []): ProjectTask
    {
        $this->as('yonetici')->post($this->url('/projeler/p'), ['name' => 'Web', 'status' => 'active', 'priority' => 'normal', 'color' => '#2F2A6B'])->assertRedirect();
        $this->inA();
        $project = Project::where('name', 'Web')->firstOrFail();
        ProjectMember::create(['project_id' => $project->id, 'membership_id' => $this->m['uye']->id, 'role' => 'member']);
        $board = ProjectBoard::where('project_id', $project->id)->firstOrFail();

        return ProjectTask::create($attrs + [
            'project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $board->columns()->orderBy('position')->first()->id,
            'title' => 'Logo hazırla', 'priority' => 'normal', 'position' => 1, 'created_by_membership_id' => $this->m['yonetici']->id,
        ]);
    }

    private function assign(ProjectTask $task, string $by, string $to, string $title = 'Logo hazırla')
    {
        return $this->as($by)->put($this->url('/projeler/gorev/'.$task->id), ['title' => $title, 'priority' => 'normal', 'assignee_membership_id' => $this->m[$to]->id]);
    }

    public function test_atanan_kisiye_bildirim_gider_atayana_gitmez(): void
    {
        Notification::fake();
        $task = $this->makeTask();

        $this->assign($task, 'yonetici', 'uye')->assertRedirect();

        Notification::assertSentTo($this->u['uye'], ProjectsNotification::class, fn ($n) => $n->title() === 'Size bir görev atandı' && str_contains($n->body(), 'Logo hazırla'));
        Notification::assertNotSentTo($this->u['yonetici'], ProjectsNotification::class);
    }

    public function test_kendine_atayinca_ve_ayni_kisiyi_tekrar_atayinca_bildirim_gitmez(): void
    {
        Notification::fake();
        $task = $this->makeTask();
        ProjectMember::where('membership_id', $this->m['yonetici']->id)->exists() || ProjectMember::create(['project_id' => $task->project_id, 'membership_id' => $this->m['yonetici']->id, 'role' => 'manager']);

        $this->assign($task, 'yonetici', 'yonetici');
        Notification::assertNothingSent();

        $this->assign($task, 'yonetici', 'uye');
        $this->assign($task, 'yonetici', 'uye', 'Başlık değişti');
        Notification::assertSentToTimes($this->u['uye'], ProjectsNotification::class, 1);
    }

    public function test_tercih_kapaliysa_bildirim_gitmez_ve_tercih_sadece_kullaniciya_aittir(): void
    {
        Notification::fake();
        $task = $this->makeTask();
        $this->as('uye')->put($this->url('/projeler/bildirim-tercihleri'), ['due_days' => 2, 'notify_commented' => 1])->assertRedirect();

        $this->assign($task, 'yonetici', 'uye');

        Notification::assertNothingSent();
        $this->inA();
        $this->assertFalse(ProjectUserPreference::forMembership($this->m['uye']->id)->notify_assigned);
        $this->assertTrue(ProjectUserPreference::forMembership($this->m['yonetici']->id)->notify_assigned);
    }

    public function test_yorumda_ilgililere_gider_yazara_gitmez(): void
    {
        Notification::fake();
        $task = $this->makeTask(['assignee_membership_id' => $this->m['uye']->id]);

        $this->as('yonetici')->post($this->url('/projeler/gorev/'.$task->id.'/yorum'), ['body' => 'Rengi değiştir'])->assertRedirect();

        Notification::assertSentTo($this->u['uye'], ProjectsNotification::class, fn ($n) => $n->title() === 'Görevde yeni yorum' && str_contains($n->body(), 'Yonetici Kişi'));
        Notification::assertNotSentTo($this->u['yonetici'], ProjectsNotification::class);
    }

    public function test_projeye_eklenen_kullaniciya_bildirim_gider(): void
    {
        Notification::fake();
        $task = $this->makeTask();
        ProjectMember::where('project_id', $task->project_id)->where('membership_id', $this->m['uye']->id)->delete();

        $this->as('yonetici')->post($this->url('/projeler/p/'.$task->project_id.'/uyeler'), ['membership_id' => $this->m['uye']->id, 'role' => 'member'])->assertRedirect();

        Notification::assertSentTo($this->u['uye'], ProjectsNotification::class, fn ($n) => $n->title() === 'Bir projeye eklendiniz');
    }

    public function test_teslim_hatirlatma_ozet_gonderir_bir_kez_ve_tarih_degisince_yeniden(): void
    {
        Notification::fake();
        $soon = $this->makeTask(['assignee_membership_id' => $this->m['uye']->id, 'due_date' => today()->addDay()->toDateString()]);
        ProjectTask::create([
            'project_id' => $soon->project_id, 'board_id' => $soon->board_id, 'column_id' => $soon->column_id, 'title' => 'Geciken iş', 'priority' => 'normal', 'position' => 2,
            'assignee_membership_id' => $this->m['uye']->id, 'due_date' => today()->subDays(3)->toDateString(),
        ]);
        ProjectTask::create([
            'project_id' => $soon->project_id, 'board_id' => $soon->board_id, 'column_id' => $soon->column_id, 'title' => 'Uzak iş', 'priority' => 'normal', 'position' => 3,
            'assignee_membership_id' => $this->m['uye']->id, 'due_date' => today()->addDays(10)->toDateString(),
        ]);

        Artisan::call('projects:teslim-hatirlat');
        Notification::assertSentToTimes($this->u['uye'], ProjectsNotification::class, 1);
        Notification::assertSentTo($this->u['uye'], ProjectsNotification::class, fn ($n) => str_contains($n->body(), '1 görevin teslimi yaklaşıyor') && str_contains($n->body(), '1 görevin teslim tarihi geçti') && ! str_contains($n->body(), 'Uzak iş'));

        Artisan::call('projects:teslim-hatirlat');
        Notification::assertSentToTimes($this->u['uye'], ProjectsNotification::class, 1);

        $this->inA();
        $this->assertNotNull($soon->fresh()->due_reminded_at);
        // teslim tarihi değişince işaret sıfırlanır
        $this->as('yonetici')->put($this->url('/projeler/gorev/'.$soon->id), ['title' => 'Logo hazırla', 'priority' => 'normal', 'assignee_membership_id' => $this->m['uye']->id, 'due_date' => today()->addDays(2)->toDateString()]);
        $this->inA();
        $this->assertNull($soon->fresh()->due_reminded_at);
        Artisan::call('projects:teslim-hatirlat');
        Notification::assertSentToTimes($this->u['uye'], ProjectsNotification::class, 2);
    }

    public function test_tamamlanan_gorev_icin_hatirlatma_gitmez(): void
    {
        Notification::fake();
        $this->makeTask(['assignee_membership_id' => $this->m['uye']->id, 'due_date' => today()->toDateString(), 'completed_at' => now()]);

        Artisan::call('projects:teslim-hatirlat');

        Notification::assertNothingSent();
    }

    public function test_tercih_sayfasi_acilir_ve_baska_firmanin_tercihi_gorunmez(): void
    {
        $this->as('uye')->get($this->url('/projeler/bildirim-tercihleri'))->assertOk()->assertSee('Bildirim Tercihleri');
        $this->as('bsahip')->put($this->url('/projeler/bildirim-tercihleri', 'firmab'), ['due_days' => 5, 'notify_assigned' => 1])->assertRedirect();

        app(CurrentOrganization::class)->clear();
        app(CurrentOrganization::class)->set($this->a);
        $this->assertSame(0, ProjectUserPreference::count());
        app(CurrentOrganization::class)->clear();
        app(CurrentOrganization::class)->set($this->b);
        $this->assertSame(1, ProjectUserPreference::count());
    }

    public function test_gecersiz_gun_sayisi_reddedilir(): void
    {
        $this->as('uye')->put($this->url('/projeler/bildirim-tercihleri'), ['due_days' => 99])->assertSessionHasErrors('due_days');
    }
}
