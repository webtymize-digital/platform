<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Billing\Models\BillingProfile;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Tenancy\OrganizationScope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 5]);
        BillingProfile::create([
            'organization_id' => $this->b->id, 'type' => 'corporate', 'company_title' => 'B Gizli AŞ', 'tax_number' => '9999999999',
            'tax_office' => 'X', 'city' => 'İzmir', 'district' => 'Bornova', 'address' => 'Adres', 'postal_code' => '35000', 'email' => 'b@test.com',
        ]);

        foreach (['owner', 'admin'] as $role) {
            $this->u[$role] = User::create(['name' => $role, 'email' => $role.'@test.com', 'password' => 'x']);
            Membership::create(['organization_id' => $this->a->id, 'user_id' => $this->u[$role]->id, 'role' => $role]);
        }
    }

    private function loginAs(string $role)
    {
        return $this->actingAs($this->u[$role], 'web')->withSession([LoginController::SESSION_KEY => $this->a->id]);
    }

    private function url(string $path = '/odeme'): string
    {
        return 'http://firmaa.'.config('platform.domain').$path;
    }

    private function corporate(array $override = []): array
    {
        return $override + [
            'type' => 'corporate', 'company_title' => 'A Teknoloji Ltd. Şti.', 'tax_number' => '1234567890', 'tax_office' => 'Karşıyaka',
            'city' => 'İzmir', 'district' => 'Çiğli', 'address' => 'Atatürk Cad. No: 1', 'postal_code' => '35620', 'email' => 'fatura@a.com',
        ];
    }

    private function profileOf(Organization $org): ?BillingProfile
    {
        return BillingProfile::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $org->id)->first();
    }

    public function test_sahip_kurumsal_fatura_bilgisi_girer(): void
    {
        $this->loginAs('owner')->get($this->url())->assertOk()->assertSee('Kurumsal')->assertSee('Bireysel')->assertDontSee('B Gizli AŞ');

        $this->loginAs('owner')->put($this->url(), $this->corporate())->assertSessionHasNoErrors();

        $profile = $this->profileOf($this->a);
        $this->assertSame('A Teknoloji Ltd. Şti.', $profile->company_title);
        $this->assertSame('1234567890', $profile->tax_number);
        $this->assertDatabaseHas('audit_logs', ['action' => 'billing.updated', 'organization_id' => $this->a->id]);
    }

    public function test_kurumsalda_vkn_10_hane_ve_zorunlu_alanlar(): void
    {
        $this->loginAs('owner')->put($this->url(), $this->corporate(['tax_number' => '12345']))->assertSessionHasErrors('tax_number');
        $this->loginAs('owner')->put($this->url(), $this->corporate(['company_title' => '', 'tax_office' => '']))->assertSessionHasErrors(['company_title', 'tax_office']);
        $this->assertNull($this->profileOf($this->a));
    }

    public function test_bireysel_fatura_ad_soyad_ulke_ister_ve_kurumsal_alanlari_temizler(): void
    {
        $this->loginAs('owner')->put($this->url(), $this->corporate())->assertSessionHasNoErrors();

        $individual = ['type' => 'individual', 'city' => 'İzmir', 'district' => 'Çiğli', 'address' => 'Ev adresi', 'postal_code' => '35620', 'email' => 'ayse@a.com'];
        $this->loginAs('owner')->put($this->url(), $individual)->assertSessionHasErrors(['first_name', 'last_name', 'country']);

        $this->loginAs('owner')->put($this->url(), $individual + ['first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'country' => 'Türkiye'])->assertSessionHasNoErrors();

        $profile = $this->profileOf($this->a);
        $this->assertSame('individual', $profile->type);
        $this->assertSame('Ayşe Yılmaz', $profile->displayName());
        $this->assertNull($profile->tax_number);
        $this->assertNull($profile->company_title);
    }

    public function test_yonetici_odeme_sayfasini_goremez(): void
    {
        $this->loginAs('admin')->get($this->url())->assertForbidden();
        $this->loginAs('admin')->put($this->url(), $this->corporate())->assertForbidden();
    }

    public function test_baska_firmanin_fatura_bilgisi_degismez(): void
    {
        $this->loginAs('owner')->put($this->url(), $this->corporate())->assertSessionHasNoErrors();

        $this->assertSame('B Gizli AŞ', $this->profileOf($this->b)->company_title);
        $this->assertSame(2, BillingProfile::withoutGlobalScope(OrganizationScope::class)->count());
    }
}
