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
use Modules\Projects\Models\ProjectSavedFilter;
use Modules\Projects\Models\ProjectTask;
use Tests\TestCase;

/** Görev arama (yetki, filtreler, CSV), kayıtlı filtreler ve raporlar; A/B firma izolasyonu. */
class ProjectsSearchReportsTest extends TestCase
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

    private function project(string $name = 'Web'): Project
    {
        $this->as('yonetici')->post($this->url('/projeler/p'), ['name' => $name, 'status' => 'active', 'priority' => 'normal', 'color' => '#2F2A6B'])->assertRedirect();
        $this->inA();
        $p = Project::where('name', $name)->firstOrFail();
        ProjectMember::firstOrCreate(['project_id' => $p->id, 'membership_id' => $this->m['uye']->id], ['role' => 'member']);

        return $p;
    }

    private function task(Project $p, string $title, array $attrs = []): ProjectTask
    {
        $board = ProjectBoard::where('project_id', $p->id)->firstOrFail();

        return ProjectTask::create($attrs + ['project_id' => $p->id, 'board_id' => $board->id, 'column_id' => $board->columns()->first()->id, 'title' => $title, 'priority' => 'normal', 'position' => 1]);
    }

    public function test_arama_baslik_ve_aciklamada_bulur_ve_uye_olunmayan_projeyi_gostermez(): void
    {
        $p = $this->project('Gizli');
        $this->task($p, 'Logo tasarımı');
        $this->task($p, 'Başka iş', ['description' => 'afiş hazırlanacak']);

        $this->as('uye')->get($this->url('/projeler/ara?q=logo'))->assertOk()->assertSee('Logo tasarımı')->assertDontSee('Başka iş');
        $this->as('uye')->get($this->url('/projeler/ara?q='.urlencode('afiş')))->assertOk()->assertSee('Başka iş');
        $this->as('disarida')->get($this->url('/projeler/ara?q=logo'))->assertOk()->assertDontSee('Logo tasarımı');
        $this->as('disarida')->get($this->url('/projeler/ara?proje='.$p->id))->assertOk()->assertDontSee('Logo tasarımı');
    }

    public function test_filtreler_durum_kisi_oncelik_etiket_tarih(): void
    {
        $p = $this->project();
        $this->task($p, 'Açık iş', ['assignee_membership_id' => $this->m['uye']->id, 'priority' => 'urgent', 'labels' => ['ACİL']]);
        $this->task($p, 'Biten iş', ['completed_at' => now()]);
        $this->task($p, 'Geciken iş', ['due_date' => today()->subDays(2)->toDateString()]);
        $this->task($p, 'Gelecek iş', ['due_date' => today()->addDays(20)->toDateString()]);

        $get = fn (string $qs) => $this->as('uye')->get($this->url('/projeler/ara?'.$qs));
        $get('')->assertSee('Açık iş')->assertDontSee('Biten iş');
        $get('durum=bitti')->assertSee('Biten iş')->assertDontSee('Açık iş');
        $get('durum=geciken')->assertSee('Geciken iş')->assertDontSee('Gelecek iş');
        $get('kisi=ben')->assertSee('Açık iş')->assertDontSee('Geciken iş');
        $get('kisi=yok')->assertSee('Geciken iş')->assertDontSee('Açık iş');
        $get('oncelik=urgent')->assertSee('Açık iş')->assertDontSee('Geciken iş');
        $get('etiket='.urlencode('ACİL'))->assertSee('Açık iş')->assertDontSee('Geciken iş');
        $get('bas='.today()->addDays(10)->toDateString())->assertSee('Gelecek iş')->assertDontSee('Geciken iş');
        $get('bit='.today()->toDateString().'&durum=hepsi')->assertSee('Geciken iş')->assertDontSee('Gelecek iş');
        $get('durum=saçma&oncelik=xx&bas=bozuk')->assertOk();
    }

    public function test_csv_indirilir_ve_formul_karakterleri_etkisiz_hale_gelir(): void
    {
        $p = $this->project();
        $this->task($p, '=1+1', ['labels' => ['a']]);
        $gizli = $this->project('Gizli CSV');
        ProjectMember::where('project_id', $gizli->id)->where('membership_id', $this->m['uye']->id)->delete();
        $this->task($gizli, 'Görünmemeli');

        $resp = $this->as('uye')->get($this->url('/projeler/ara?csv=1'));
        $resp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $resp->headers->get('content-type'));
        $body = $resp->streamedContent();
        $this->assertStringContainsString('Proje;Görev;Sütun', $body);
        $this->assertStringContainsString("'=1+1", $body);
        $this->assertStringNotContainsString('Görünmemeli', $body);
    }

    public function test_filtre_kaydedilir_silinir_ve_baskasininki_silinemez(): void
    {
        $this->as('uye')->post($this->url('/projeler/ara/kaydet'), ['name' => 'Gecikenler', 'f' => ['durum' => 'geciken', 'hack' => 'x']])->assertRedirect();
        $this->inA();
        $f = ProjectSavedFilter::where('name', 'Gecikenler')->firstOrFail();
        $this->assertSame(['durum' => 'geciken'], $f->params);

        $this->as('uye')->get($this->url('/projeler/ara'))->assertSee('Gecikenler');
        $this->as('yonetici')->get($this->url('/projeler/ara'))->assertDontSee('Gecikenler');
        $this->as('yonetici')->delete($this->url('/projeler/ara/kayitli/'.$f->id))->assertNotFound();
        $this->as('uye')->delete($this->url('/projeler/ara/kayitli/'.$f->id))->assertRedirect();
        $this->inA();
        $this->assertSame(0, ProjectSavedFilter::count());
    }

    public function test_kayitli_filtre_baska_firmaya_sizmaz(): void
    {
        $this->as('bsahip')->post($this->url('/projeler/ara/kaydet', 'firmab'), ['name' => 'B filtresi', 'f' => ['q' => 'x']])->assertRedirect();
        $this->as('uye')->get($this->url('/projeler/ara'))->assertOk()->assertDontSee('B filtresi');
        $this->inA();
        $this->assertSame(0, ProjectSavedFilter::count());
    }

    public function test_rapor_sayilari_is_yuku_ve_yetki(): void
    {
        $p = $this->project('Rapor Projesi');
        $this->task($p, 'A', ['assignee_membership_id' => $this->m['uye']->id, 'due_date' => today()->subDay()->toDateString()]);
        $this->task($p, 'B', ['assignee_membership_id' => $this->m['uye']->id]);
        $this->task($p, 'C', ['assignee_membership_id' => $this->m['uye']->id, 'completed_at' => now()->subDays(2)]);
        $this->task($p, 'D');

        $resp = $this->as('uye')->get($this->url('/projeler/raporlar'));
        $resp->assertOk()->assertSee('Kişi bazlı iş yükü')->assertSee('Uye Kişi')
            ->assertSee('2 açık')->assertSee('1 geciken')->assertSee('son 30 günde 1 tamamlandı')
            ->assertSee('1 / 4 · %25');
        $this->as('disarida')->get($this->url('/projeler/raporlar'))->assertOk()->assertDontSee('Rapor Projesi')->assertDontSee('Uye Kişi');
        $this->as('uye')->get($this->url('/projeler/raporlar?proje=999999'))->assertOk();
    }
}
