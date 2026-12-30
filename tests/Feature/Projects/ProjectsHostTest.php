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
use Tests\TestCase;

/** projects.<domain> ürün adresi: şirketin kendi firmasının Projects ürününe, sol menülü kabukla açılır. */
class ProjectsHostTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Membership $membership;

    protected function setUp(): void
    {
        parent::setUp();

        config(['platform.own_organization' => 'kendimiz']);
        $org = Organization::create(['name' => 'Kendimiz AŞ', 'subdomain' => 'kendimiz', 'user_capacity' => 10]);
        app(CurrentOrganization::class)->clear();
        $subscription = Subscription::create(['organization_id' => $org->id]);
        SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'projects', 'starts_at' => now()->subDay()->toDateString()]);

        $this->user = User::create(['name' => 'Sahip Kişi', 'email' => 'sahip@test.com', 'password' => 'x']);
        $this->membership = Membership::create(['organization_id' => $org->id, 'user_id' => $this->user->id, 'role' => 'owner'])->fresh();
        ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->membership->id, 'product_key' => 'projects', 'role' => 'manager']);
    }

    private function host(string $sub = 'projects'): string
    {
        return "http://{$sub}.".config('platform.domain');
    }

    private function signedIn()
    {
        return $this->actingAs($this->user, 'web')->withSession([LoginController::SESSION_KEY => $this->membership->organization_id]);
    }

    public function test_urun_adresi_sol_menulu_kabukla_acilir(): void
    {
        $this->signedIn()->get($this->host().'/projeler')->assertOk()
            ->assertSee('Webtymize Projects')
            ->assertSee('Görevlerim')
            ->assertSee('Projeler')
            ->assertSee('Hakkında');
    }

    public function test_sol_menude_takvim_arama_raporlar_ve_tercihler_gorunur(): void
    {
        $this->signedIn()->get($this->host().'/projeler')->assertOk()
            ->assertSee('Takvim')->assertSee('Görev Ara')->assertSee('Raporlar')->assertSee('Bildirim Tercihleri');
    }

    public function test_kb_adresi_ayni_urune_baglanir(): void
    {
        $this->signedIn()->get($this->host('kb').'/projeler')->assertOk()->assertSee('Webtymize Projects');
    }

    public function test_giris_sayfasi_urun_adini_gosterir(): void
    {
        $this->get($this->host().'/giris')->assertOk()->assertSee('Webtymize Projects');
    }

    public function test_hakkinda_sayfasi_surumu_gosterir(): void
    {
        $this->signedIn()->get($this->host().'/projeler/hakkinda')->assertOk()->assertSee(\Modules\Projects\Support\Info::VERSION);
    }
}
