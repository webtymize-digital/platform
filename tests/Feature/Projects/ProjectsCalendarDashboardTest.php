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
use Modules\Projects\Models\ProjectBoard;
use Modules\Projects\Models\ProjectMember;
use Modules\Projects\Models\ProjectTask;
use Tests\TestCase;

/** Takvim (ay/hafta/gün, yetki ve filtre) ve ana sayfa kartları (gizle/göster, firma izolasyonu). */
class ProjectsCalendarDashboardTest extends TestCase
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

        foreach (['yonetici' => [$this->a, 'member', 'manager'], 'uye' => [$this->a, 'member', 'staff'], 'disarida' => [$this->a, 'member', 'staff'], 'bsahip' => [$this->b, 'owner', 'manager']] as $key => [$org, $role, $pr]) {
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

    private function makeProject(string $name, string $manager = 'yonetici'): Project
    {
        $this->as($manager)->post($this->url('/projeler/p'), ['name' => $name, 'status' => 'active', 'priority' => 'normal', 'color' => '#2F2A6B'])->assertRedirect();
        $this->inA();

        return Project::where('name', $name)->firstOrFail();
    }

    private function task(Project $p, string $title, ?string $due, ?int $assignee = null): ProjectTask
    {
        $board = ProjectBoard::where('project_id', $p->id)->firstOrFail();

        return ProjectTask::create([
            'project_id' => $p->id, 'board_id' => $board->id, 'column_id' => $board->columns()->first()->id, 'title' => $title, 'priority' => 'normal',
            'position' => 1, 'due_date' => $due, 'assignee_membership_id' => $assignee,
        ]);
    }

    public function test_takvim_ay_hafta_gun_gorunumlerinde_gorevi_gosterir(): void
    {
        $p = $this->makeProject('Web');
        $this->task($p, 'Logo teslimi', '2027-03-10');

        $this->as('yonetici')->get($this->url('/projeler/takvim?gorunum=ay&tarih=2027-03-01'))->assertOk()->assertSee('Mart 2027')->assertSee('Logo teslimi');
        $this->as('yonetici')->get($this->url('/projeler/takvim?gorunum=hafta&tarih=2027-03-10'))->assertOk()->assertSee('Logo teslimi');
        $this->as('yonetici')->get($this->url('/projeler/takvim?gorunum=gun&tarih=2027-03-10'))->assertOk()->assertSee('Logo teslimi');
        $this->as('yonetici')->get($this->url('/projeler/takvim?gorunum=gun&tarih=2027-03-11'))->assertOk()->assertDontSee('Logo teslimi')->assertSee('teslim edilecek görev yok');
        $this->as('yonetici')->get($this->url('/projeler/takvim?gorunum=ay&tarih=2027-04-15'))->assertOk()->assertDontSee('Logo teslimi');
    }

    public function test_takvimde_uye_olunmayan_projenin_gorevi_gorunmez(): void
    {
        $p = $this->makeProject('Gizli Proje');
        $this->task($p, 'Gizli görev', '2027-03-10');

        $this->as('disarida')->get($this->url('/projeler/takvim?tarih=2027-03-01'))->assertOk()->assertDontSee('Gizli görev');
        $this->as('disarida')->get($this->url('/projeler/takvim?tarih=2027-03-01&proje='.$p->id))->assertOk()->assertDontSee('Gizli görev');
    }

    public function test_takvim_yalnizca_bana_atananlar_ve_proje_filtresi(): void
    {
        $p = $this->makeProject('Web');
        ProjectMember::create(['project_id' => $p->id, 'membership_id' => $this->m['uye']->id, 'role' => 'member']);
        $this->task($p, 'Benim işim', '2027-03-10', $this->m['uye']->id);
        $this->task($p, 'Başkasının işi', '2027-03-11', $this->m['yonetici']->id);

        $this->as('uye')->get($this->url('/projeler/takvim?tarih=2027-03-01&benim=1'))->assertOk()->assertSee('Benim işim')->assertDontSee('Başkasının işi');
        $this->as('uye')->get($this->url('/projeler/takvim?tarih=2027-03-01'))->assertOk()->assertSee('Benim işim')->assertSee('Başkasının işi');
    }

    public function test_takvim_gecersiz_gorunum_ve_tarihte_bozulmaz(): void
    {
        $this->as('yonetici')->get($this->url('/projeler/takvim?gorunum=xx&tarih=saçma'))->assertOk()->assertSee('Takvim');
    }

    public function test_takvim_baska_firmanin_gorevini_gostermez(): void
    {
        app(CurrentOrganization::class)->clear();
        app(CurrentOrganization::class)->set($this->b);
        $this->as('bsahip')->post($this->url('/projeler/p', 'firmab'), ['name' => 'B Projesi', 'status' => 'active', 'priority' => 'normal', 'color' => '#2F2A6B'])->assertRedirect();
        app(CurrentOrganization::class)->clear();
        app(CurrentOrganization::class)->set($this->b);
        $this->task(Project::where('name', 'B Projesi')->firstOrFail(), 'B görevi', '2027-03-10');

        $this->as('yonetici')->get($this->url('/projeler/takvim?tarih=2027-03-01'))->assertOk()->assertDontSee('B görevi');
    }

    public function test_ana_sayfa_kartlari_gizlenir_ve_geri_acilir(): void
    {
        $p = $this->makeProject('Web');
        $this->task($p, 'Bu hafta işi', today()->addDay()->toDateString(), $this->m['yonetici']->id);

        $this->as('yonetici')->get($this->url('/projeler'))->assertOk()
            ->assertSee('<h2>Proje ilerlemesi</h2>', false)->assertSee('<h2>Bu hafta teslim</h2>', false)->assertSee('Bu hafta işi');

        $this->as('yonetici')->put($this->url('/projeler/ana-sayfa-kartlari'), ['cards' => ['stats', 'mine']])->assertRedirect();
        $this->as('yonetici')->get($this->url('/projeler'))->assertOk()
            ->assertDontSee('<h2>Proje ilerlemesi</h2>', false)->assertDontSee('<h2>Bu hafta teslim</h2>', false)->assertSee('<h2>Görevlerim</h2>', false);

        // başka kullanıcı etkilenmez
        $this->as('uye')->get($this->url('/projeler'))->assertOk()->assertSee('<h2>Son Hareketler</h2>', false);

        $this->as('yonetici')->put($this->url('/projeler/ana-sayfa-kartlari'), ['cards' => array_keys(\Modules\Projects\Models\ProjectUserPreference::CARDS)])->assertRedirect();
        $this->as('yonetici')->get($this->url('/projeler'))->assertSee('<h2>Proje ilerlemesi</h2>', false);
    }

    public function test_proje_ilerlemesi_karti_gorev_sayilarini_gosterir(): void
    {
        $p = $this->makeProject('Web');
        $this->task($p, 'A', null);
        $done = $this->task($p, 'B', null);
        $done->update(['completed_at' => now()]);

        $this->as('yonetici')->get($this->url('/projeler'))->assertOk()->assertSee('1 / 2 · %50');
    }
}
