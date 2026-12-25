<?php

namespace Tests\Feature\Admin;

use App\Admin\Models\AdminUser;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Subscriptions\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrganizationDeletionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(AdminUser::create(['name' => 'Y', 'email' => 'y@webtymize.test', 'password' => 'cok-gizli-sifre']), 'admin');

        $this->a = Organization::create(['name' => 'Silinecek', 'subdomain' => 'silinecek', 'user_capacity' => 5]);
        $this->b = Organization::create(['name' => 'Kalacak', 'subdomain' => 'kalacak', 'user_capacity' => 5]);
        Subscription::create(['organization_id' => $this->a->id]);

        $yalniz = User::create(['name' => 'Yalnız', 'email' => 'yalniz@test.com', 'password' => 'x']);
        $ortak = User::create(['name' => 'Ortak', 'email' => 'ortak@test.com', 'password' => 'x']);
        Membership::create(['organization_id' => $this->a->id, 'user_id' => $yalniz->id, 'role' => 'owner']);
        Membership::create(['organization_id' => $this->a->id, 'user_id' => $ortak->id, 'role' => 'member']);
        Membership::create(['organization_id' => $this->b->id, 'user_id' => $ortak->id, 'role' => 'member']);
    }

    private function panel(string $path): string
    {
        return 'http://panel.'.config('platform.domain').$path;
    }

    public function test_dogru_onayla_firma_ve_bagli_kayitlari_silinir(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('organizations/'.$this->a->id.'/files/2026/12/x.txt', 'x');
        Storage::disk('local')->put('organizations/'.$this->b->id.'/files/2026/12/y.txt', 'y');

        $this->delete($this->panel('/firmalar/'.$this->a->id), ['confirm' => 'silinecek'])
            ->assertSessionHasNoErrors()
            ->assertRedirect($this->panel('/firmalar'));

        $this->assertDatabaseMissing('organizations', ['id' => $this->a->id]);
        $this->assertDatabaseMissing('memberships', ['organization_id' => $this->a->id]);
        $this->assertDatabaseMissing('subscriptions', ['organization_id' => $this->a->id]);
        $this->assertDatabaseMissing('users', ['email' => 'yalniz@test.com']);      // başka firması yok
        $this->assertDatabaseHas('users', ['email' => 'ortak@test.com']);            // başka firmada üye
        $this->assertDatabaseHas('organizations', ['id' => $this->b->id]);
        $this->assertDatabaseHas('memberships', ['organization_id' => $this->b->id]);
        Storage::disk('local')->assertMissing('organizations/'.$this->a->id.'/files/2026/12/x.txt');
        Storage::disk('local')->assertExists('organizations/'.$this->b->id.'/files/2026/12/y.txt');
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.deleted', 'organization_id' => null]);
    }

    public function test_yanlis_ya_da_eksik_onayla_silinmez(): void
    {
        $this->delete($this->panel('/firmalar/'.$this->a->id), ['confirm' => 'baska'])->assertSessionHasErrors('confirm');
        $this->delete($this->panel('/firmalar/'.$this->a->id))->assertSessionHasErrors('confirm');

        $this->assertDatabaseHas('organizations', ['id' => $this->a->id]);
        $this->assertDatabaseHas('users', ['email' => 'yalniz@test.com']);
    }

    public function test_silme_alani_firma_sayfasinda_gorunur(): void
    {
        $this->get($this->panel('/firmalar/'.$this->a->id))->assertOk()->assertSee('Firmayı Sil')->assertSee('silinecek');
    }
}
