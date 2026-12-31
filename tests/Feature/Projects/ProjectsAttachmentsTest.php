<?php

namespace Tests\Feature\Projects;

use App\Core\Authentication\Http\LoginController;
use App\Core\Files\Models\StoredFile;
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
use Modules\Projects\Models\ProjectActivity;
use Modules\Projects\Models\ProjectBoard;
use Modules\Projects\Models\ProjectMember;
use Modules\Projects\Models\ProjectTask;
use Tests\TestCase;

/** Görev ekleri (yükleme, indirme, silme, yetki, firma izolasyonu) ve Kanboard eklerinin zip ile aktarımı. */
class ProjectsAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];
    private Project $project;
    private ProjectTask $task;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 20, 'storage_mb' => 100]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 20, 'storage_mb' => 100]);
        foreach ([$this->a, $this->b] as $org) {
            app(CurrentOrganization::class)->clear();
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'projects', 'starts_at' => now()->subDay()->toDateString()]);
        }
        app(CurrentOrganization::class)->clear();

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager', 'sahip@test.com'], 'uye' => [$this->a, 'member', 'staff', 'uye@test.com'], 'uye2' => [$this->a, 'member', 'staff', 'uye2@test.com'],
            'gorur' => [$this->a, 'member', 'viewer', 'gorur@test.com'], 'disarida' => [$this->a, 'member', 'staff', 'disarida@test.com'], 'bsahip' => [$this->b, 'owner', 'manager', 'bsahip@test.com'],
        ] as $key => [$org, $role, $pr, $email]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $email, 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'projects', 'role' => $pr]);
        }

        $this->as('sahip')->post($this->url('/projeler/p'), ['name' => 'Web', 'status' => 'active', 'priority' => 'normal', 'color' => '#2F2A6B'])->assertRedirect();
        $this->inA();
        $this->project = Project::where('name', 'Web')->firstOrFail();
        foreach (['uye' => 'member', 'uye2' => 'member', 'gorur' => 'viewer'] as $k => $role) {
            ProjectMember::create(['project_id' => $this->project->id, 'membership_id' => $this->m[$k]->id, 'role' => $role]);
        }
        $board = ProjectBoard::where('project_id', $this->project->id)->firstOrFail();
        $this->task = ProjectTask::create(['project_id' => $this->project->id, 'board_id' => $board->id, 'column_id' => $board->columns()->first()->id, 'title' => 'Logo', 'priority' => 'normal', 'position' => 1]);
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

    private function upload(string $as, ?UploadedFile $file = null)
    {
        return $this->as($as)->post($this->url('/projeler/gorev/'.$this->task->id.'/dosya'), ['dosya' => $file ?? UploadedFile::fake()->create('taslak.pdf', 20, 'application/pdf')]);
    }

    public function test_uye_dosya_yukler_gecmise_yazilir_ve_panelde_gorunur(): void
    {
        $this->upload('uye')->assertRedirect();

        $this->inA();
        $f = StoredFile::where('owner_id', $this->task->id)->firstOrFail();
        $this->assertSame('taslak.pdf', $f->original_name);
        $this->assertTrue(ProjectActivity::where('task_id', $this->task->id)->where('event', 'file.added')->exists());
        $this->as('uye2')->get($this->url('/projeler/gorev/'.$this->task->id), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('taslak.pdf')->assertSee('/indir');
    }

    public function test_goruntuleyici_yukleyemez_ve_gecersiz_tur_reddedilir(): void
    {
        $this->upload('gorur')->assertForbidden();
        $this->upload('disarida')->assertNotFound();

        $this->upload('uye', UploadedFile::fake()->create('virus.exe', 10))->assertRedirect()->assertSessionHas('error');
        $this->inA();
        $this->assertSame(0, StoredFile::count());
    }

    public function test_proje_uyesi_indirir_uye_olmayan_ve_baska_firma_indiremez(): void
    {
        $this->upload('uye');
        $this->inA();
        $id = StoredFile::firstOrFail()->id;

        $this->as('uye2')->get($this->url('/dosyalar/'.$id.'/indir'))->assertOk();
        $this->as('gorur')->get($this->url('/dosyalar/'.$id.'/indir'))->assertOk();
        $this->as('sahip')->get($this->url('/dosyalar/'.$id.'/indir'))->assertOk();
        $this->as('disarida')->get($this->url('/dosyalar/'.$id.'/indir'))->assertForbidden();
        $this->as('bsahip')->get($this->url('/dosyalar/'.$id.'/indir', 'firmab'))->assertNotFound();
    }

    public function test_dosyayi_yukleyen_ya_da_firma_yoneticisi_siler_digerleri_silemez(): void
    {
        $this->upload('uye');
        $this->inA();
        $f = StoredFile::firstOrFail();

        $this->as('uye2')->delete($this->url('/dosyalar/'.$f->id))->assertForbidden();
        $this->as('uye')->delete($this->url('/dosyalar/'.$f->id))->assertRedirect();
        $this->inA();
        $this->assertSame(0, StoredFile::count());
    }

    public function test_gorev_ve_proje_silinince_dosyalar_diskten_de_silinir(): void
    {
        $this->upload('uye');
        $this->inA();
        $path = StoredFile::firstOrFail()->getRawOriginal('path');
        Storage::disk('local')->assertExists($path);

        $this->as('sahip')->delete($this->url('/projeler/gorev/'.$this->task->id))->assertRedirect();
        $this->inA();
        $this->assertSame(0, StoredFile::count());
        Storage::disk('local')->assertMissing($path);

        $board = ProjectBoard::where('project_id', $this->project->id)->firstOrFail();
        $t2 = ProjectTask::create(['project_id' => $this->project->id, 'board_id' => $board->id, 'column_id' => $board->columns()->first()->id, 'title' => 'B', 'priority' => 'normal', 'position' => 2]);
        $this->task = $t2;
        $this->upload('uye');
        $this->inA();
        $this->assertSame(1, StoredFile::count());
        $this->as('sahip')->delete($this->url('/projeler/p/'.$this->project->id))->assertRedirect();
        $this->inA();
        $this->assertSame(0, StoredFile::count());
    }

    // ── Kanboard eklerinin aktarımı ──────────────────────────────────────────────────────────

    private function kbJson(bool $withPaths = true): string
    {
        $ts = 1747139522;
        $file = fn ($id, $name, $path) => ['id' => $id, 'name' => $name, 'task_id' => 100, 'size' => 10, 'date' => $ts] + ($withPaths ? ['path' => $path] : []);

        return json_encode([
            'format' => 'kanboard-aktarim', 'version' => 1, 'excluded' => [],
            'projects' => [['id' => 3, 'name' => 'Eski Proje', 'description' => '', 'is_active' => 1, 'start_date' => '', 'end_date' => '', 'owner_id' => 1]],
            'columns' => [['id' => 10, 'title' => 'Yapılacak', 'position' => 1, 'project_id' => 3, 'task_limit' => 0]],
            'users' => [['id' => 1, 'username' => 'webtymize', 'name' => '', 'email' => '', 'role' => 'app-admin', 'is_active' => 1]],
            'project_users' => [],
            'tasks' => [['id' => 100, 'title' => 'Eski görev', 'description' => '', 'date_creation' => $ts, 'project_id' => 3, 'column_id' => 10, 'owner_id' => 0, 'creator_id' => 1, 'position' => 1, 'is_active' => 1, 'date_completed' => null, 'date_due' => 0, 'date_started' => 0, 'date_modification' => $ts, 'time_estimated' => 0, 'priority' => 1, 'color_id' => 'blue']],
            'subtasks' => [], 'comments' => [], 'tags' => [], 'task_tags' => [],
            'files' => [$file(1, 'notlar.txt', 'tasks/100/abc'), $file(2, 'eski.xml', 'tasks/100/def'), $file(3, 'yok.txt', 'tasks/100/ghi')],
        ]);
    }

    private function zip(array $entries): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kbz').'.zip';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return new UploadedFile($path, 'ekler-1.zip', 'application/zip', null, true);
    }

    private function importMain(): void
    {
        $r = $this->as('sahip')->post($this->url('/projeler/kanboard-aktarimi'), ['file' => UploadedFile::fake()->createWithContent('a.json', $this->kbJson())]);
        $this->as('sahip')->post($this->url('/projeler/kanboard-aktarimi/'.basename($r->headers->get('Location')).'/aktar'))->assertOk();
    }

    private function runFiles(string $as, UploadedFile $zip, ?string $json = null)
    {
        return $this->as($as)->post($this->url('/projeler/kanboard-aktarimi/ekler'), ['json' => UploadedFile::fake()->createWithContent('kanboard-aktarim.json', $json ?? $this->kbJson()), 'zip' => $zip]);
    }

    public function test_eski_ekler_zipten_goreve_baglanir_uygunsuzlar_raporlanir(): void
    {
        $this->importMain();
        $zip = $this->zip(['files/tasks/100/abc' => 'merhaba dunya', 'files/tasks/100/def' => '<x/>', '../kotu' => 'x']);

        $this->runFiles('sahip', $zip)->assertOk()->assertSee('Ek Aktarımı Tamamlandı')->assertSee('eski.xml: bu dosya türü desteklenmiyor');

        $this->inA();
        $task = ProjectTask::where('kanboard_id', 100)->firstOrFail();
        $files = $task->files()->get();
        $this->assertSame(['notlar.txt'], $files->pluck('original_name')->all());
        $this->assertSame($task->id, (int) $files->first()->owner_id);
        $this->assertSame(['eski.xml', 'yok.txt'], array_values($task->legacy_files));
    }

    public function test_ayni_zip_tekrar_yuklenince_cift_dosya_olmaz(): void
    {
        $this->importMain();
        $entries = ['tasks/100/abc' => 'merhaba dunya'];

        $this->runFiles('sahip', $this->zip($entries))->assertOk();
        $this->runFiles('sahip', $this->zip($entries))->assertOk()->assertSee('Daha önce aktarılmış');

        $this->inA();
        $this->assertSame(1, StoredFile::count());
    }

    public function test_ek_aktarimi_yalnizca_sistem_yoneticisi_ve_yollu_json_ister(): void
    {
        $this->importMain();
        $this->as('uye')->get($this->url('/projeler/kanboard-aktarimi/ekler'))->assertForbidden();
        $this->runFiles('uye', $this->zip(['tasks/100/abc' => 'x']))->assertForbidden();

        $this->as('sahip')->get($this->url('/projeler/kanboard-aktarimi/ekler'))->assertOk()->assertSee('Ek dosyaları yükleyin');
        $this->runFiles('sahip', $this->zip(['tasks/100/abc' => 'x']), $this->kbJson(false))->assertSessionHasErrors('zip');
        $this->inA();
        $this->assertSame(0, StoredFile::count());
    }

    public function test_ek_aktarimi_baska_firmanin_gorevine_dosya_yazmaz(): void
    {
        $this->importMain();
        // B firmasında Kanboard'dan aktarılmış görev yok: aynı zip B'de hiçbir şeye bağlanmaz
        $this->as('bsahip')->post($this->url('/projeler/kanboard-aktarimi/ekler', 'firmab'), [
            'json' => UploadedFile::fake()->createWithContent('kanboard-aktarim.json', $this->kbJson()),
            'zip' => $this->zip(['tasks/100/abc' => 'merhaba']),
        ])->assertOk();

        foreach ([$this->a, $this->b] as $org) {
            app(CurrentOrganization::class)->clear();
            app(CurrentOrganization::class)->set($org);
            $this->assertSame(0, StoredFile::count());
        }
    }
}
