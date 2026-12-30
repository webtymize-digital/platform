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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectComment;
use Modules\Projects\Models\ProjectMember;
use Modules\Projects\Models\ProjectSubtask;
use Modules\Projects\Models\ProjectTask;
use Tests\TestCase;

/** Kanboard aktarımı: yükleme, önizleme, kişi eşleşmesi, tekrar aktarımda çift kayıt olmaması, yetki ve firma izolasyonu. */
class KanboardImportTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 20]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 20]);
        foreach ([$this->a, $this->b] as $org) {
            app(CurrentOrganization::class)->clear();
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'projects', 'starts_at' => now()->subDay()->toDateString()]);
        }
        app(CurrentOrganization::class)->clear();

        foreach (['sahip' => [$this->a, 'owner', 'manager', 'sahip@test.com'], 'ece' => [$this->a, 'member', 'staff', 'ece@test.com'], 'erisimsiz' => [$this->a, 'member', null, 'berra@test.com'], 'bsahip' => [$this->b, 'owner', 'manager', 'bsahip@test.com']] as $key => [$org, $role, $pr, $email]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $email, 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            if ($pr) {
                ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'projects', 'role' => $pr]);
            }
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

    private function fixture(): string
    {
        $ts = 1747139522;

        return json_encode([
            'format' => 'kanboard-aktarim', 'version' => 1, 'excluded' => [99],
            'projects' => [['id' => 3, 'name' => '📌 Yazılım ve Teknoloji', 'description' => '', 'is_active' => 1, 'start_date' => '', 'end_date' => '', 'owner_id' => 1]],
            'columns' => [
                ['id' => 10, 'title' => 'Henüz Başlanmadı 🔴', 'position' => 1, 'project_id' => 3, 'task_limit' => 0],
                ['id' => 11, 'title' => 'Tamamlandı✅', 'position' => 2, 'project_id' => 3, 'task_limit' => 0],
            ],
            'users' => [
                ['id' => 1, 'username' => 'webtymize', 'name' => '', 'email' => '', 'role' => 'app-admin', 'is_active' => 1],
                ['id' => 2, 'username' => 'ece', 'name' => 'Ece Hanım', 'email' => 'ECE@test.com', 'role' => 'app-manager', 'is_active' => 1],
                ['id' => 3, 'username' => 'berra', 'name' => 'Berra Üzel', 'email' => 'berra@test.com', 'role' => 'app-manager', 'is_active' => 1],
                ['id' => 4, 'username' => 'yok', 'name' => 'Hesapsız Kişi', 'email' => 'yok@yok.com', 'role' => 'app-manager', 'is_active' => 1],
            ],
            'project_users' => [['project_id' => 3, 'user_id' => 2, 'role' => 'project-manager'], ['project_id' => 3, 'user_id' => 3, 'role' => 'project-member']],
            'tasks' => [
                ['id' => 100, 'title' => 'İlk görev', 'description' => 'Açıklama', 'date_creation' => $ts, 'project_id' => 3, 'column_id' => 10, 'owner_id' => 2, 'creator_id' => 1, 'position' => 1, 'is_active' => 1, 'date_completed' => null, 'date_due' => 1745787600, 'date_started' => 0, 'date_modification' => $ts, 'time_estimated' => 2, 'priority' => 3, 'color_id' => 'blue'],
                ['id' => 101, 'title' => 'Biten görev', 'description' => '', 'date_creation' => $ts, 'project_id' => 3, 'column_id' => 11, 'owner_id' => 4, 'creator_id' => 2, 'position' => 1, 'is_active' => 0, 'date_completed' => $ts + 100, 'date_due' => 0, 'date_started' => 0, 'date_modification' => $ts + 100, 'time_estimated' => 0, 'priority' => 1, 'color_id' => 'blue'],
            ],
            'subtasks' => [['id' => 7, 'title' => 'Alt', 'status' => 2, 'task_id' => 100, 'user_id' => 2, 'position' => 1, 'time_estimated' => 0]],
            'comments' => [
                ['id' => 500, 'task_id' => 100, 'user_id' => 2, 'date_creation' => $ts, 'comment' => 'Ece yazdı'],
                ['id' => 501, 'task_id' => 100, 'user_id' => 0, 'date_creation' => $ts, 'comment' => 'Yazarı bilinmeyen'],
            ],
            'tags' => [['id' => 1, 'name' => 'ACİL', 'project_id' => 3]],
            'task_tags' => [['task_id' => 100, 'tag_id' => 1]],
            'files' => [['id' => 1, 'name' => 'tasarim.pdf', 'task_id' => 100, 'size' => 10, 'date' => $ts]],
        ]);
    }

    private function upload(string $as = 'sahip'): string
    {
        $resp = $this->as($as)->post($this->url('/projeler/kanboard-aktarimi'), ['file' => UploadedFile::fake()->createWithContent('kanboard-aktarim.json', $this->fixture())]);
        $resp->assertRedirect();

        return basename($resp->headers->get('Location'));
    }

    public function test_yalnizca_sistem_yoneticisi_aktarabilir(): void
    {
        $this->as('ece')->get($this->url('/projeler/kanboard-aktarimi'))->assertForbidden();
        $this->as('ece')->post($this->url('/projeler/kanboard-aktarimi'), ['file' => UploadedFile::fake()->createWithContent('a.json', $this->fixture())])->assertForbidden();
        $this->as('sahip')->get($this->url('/projeler/kanboard-aktarimi'))->assertOk()->assertSee('Aktarım dosyasını yükleyin');
    }

    public function test_gecersiz_dosya_reddedilir(): void
    {
        $this->as('sahip')->post($this->url('/projeler/kanboard-aktarimi'), ['file' => UploadedFile::fake()->createWithContent('a.json', '{"x":1}')])->assertSessionHasErrors('file');
    }

    public function test_onizleme_kisi_eslesmesini_ve_sayilari_gosterir_hicbir_sey_yazmaz(): void
    {
        $token = $this->upload();

        $this->as('sahip')->get($this->url('/projeler/kanboard-aktarimi/'.$token))->assertOk()
            ->assertSee('Yazılım ve Teknoloji')
            ->assertSee('Hesap var, Projects erişimi yok')
            ->assertSee('Bu e-postayla hesap yok')
            ->assertSee('E-postası yok');
        $this->inA();
        $this->assertSame(0, Project::count());
    }

    public function test_aktarim_proje_pano_gorev_yorum_ve_eslesmeyi_olusturur(): void
    {
        $token = $this->upload();
        $this->as('sahip')->post($this->url('/projeler/kanboard-aktarimi/'.$token.'/aktar'))->assertOk()->assertSee('Aktarım Tamamlandı');

        $this->inA();
        $project = Project::where('kanboard_id', 3)->firstOrFail();
        $this->assertSame('Yazılım ve Teknoloji', $project->name);
        $this->assertSame($this->m['ece']->id, $project->manager_membership_id);
        $this->assertTrue(ProjectMember::where('project_id', $project->id)->where('membership_id', $this->m['ece']->id)->where('role', 'manager')->exists());
        // Projects erişimi olmayan Berra üye yapılmaz
        $this->assertFalse(ProjectMember::where('project_id', $project->id)->where('membership_id', $this->m['erisimsiz']->id)->exists());

        $first = ProjectTask::where('kanboard_id', 100)->firstOrFail();
        $this->assertSame('urgent', $first->priority);
        $this->assertSame($this->m['ece']->id, $first->assignee_membership_id);
        $this->assertSame(120, $first->estimate_minutes);
        $this->assertSame('2025-04-28', $first->due_date->toDateString());
        $this->assertSame(['ACİL'], $first->labels);
        $this->assertSame(['tasarim.pdf'], $first->legacy_files);
        $this->assertNull($first->completed_at);

        $done = ProjectTask::where('kanboard_id', 101)->firstOrFail();
        $this->assertNotNull($done->completed_at);
        $this->assertNull($done->assignee_membership_id);
        $this->assertSame('Hesapsız Kişi', $done->legacy_assignee);
        $this->assertTrue($done->column->is_done);

        $this->assertSame(1, ProjectSubtask::where('task_id', $first->id)->whereNotNull('done_at')->count());
        $this->assertSame($this->m['ece']->id, ProjectComment::where('kanboard_id', 500)->value('membership_id'));
        $this->assertNull(ProjectComment::where('kanboard_id', 501)->value('membership_id'));
        $this->assertSame(2, ProjectComment::where('task_id', $first->id)->count());
    }

    public function test_ayni_dosya_tekrar_aktarilinca_cift_kayit_olmaz(): void
    {
        foreach ([1, 2] as $_) {
            $token = $this->upload();
            $this->as('sahip')->post($this->url('/projeler/kanboard-aktarimi/'.$token.'/aktar'))->assertOk();
        }
        $this->inA();
        $this->assertSame(1, Project::count());
        $this->assertSame(2, ProjectTask::count());
        $this->assertSame(2, ProjectComment::count());
        $this->assertSame(1, ProjectSubtask::count());
    }

    public function test_aktarim_baska_firmaya_yazmaz_ve_baska_firma_onizlemeyi_acamaz(): void
    {
        $token = $this->upload();
        $this->as('bsahip')->get($this->url('/projeler/kanboard-aktarimi/'.$token, 'firmab'))->assertNotFound();
        $this->as('bsahip')->post($this->url('/projeler/kanboard-aktarimi/'.$token.'/aktar', 'firmab'))->assertNotFound();

        $this->as('sahip')->post($this->url('/projeler/kanboard-aktarimi/'.$token.'/aktar'))->assertOk();
        app(CurrentOrganization::class)->clear();
        app(CurrentOrganization::class)->set($this->b);
        $this->assertSame(0, Project::count());
        $this->assertSame(0, ProjectTask::count());
    }

    public function test_gorev_paneli_etiket_ve_eski_ekleri_gosterir(): void
    {
        $token = $this->upload();
        $this->as('sahip')->post($this->url('/projeler/kanboard-aktarimi/'.$token.'/aktar'))->assertOk();
        $this->inA();
        $task = ProjectTask::where('kanboard_id', 100)->firstOrFail();

        $this->as('sahip')->get($this->url('/projeler/gorev/'.$task->id), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('ACİL')->assertSee('tasarim.pdf')->assertSee('Yazarı bilinmeyen')->assertSee('Kanboard');
    }
}
