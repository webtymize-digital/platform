<?php

namespace Tests\Feature\Hrm;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Modules\Hrm\Models\HrmApiKey;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmImport;
use Modules\Hrm\Models\HrmSetting;
use Modules\Hrm\Models\HrmWebhook;
use Modules\Hrm\Models\HrmWebhookDelivery;
use Modules\Hrm\Support\WebhookUrl;
use Tests\TestCase;

/** Modül 15 - zamanlayıcı kayıtları ve temizlik komutu. */
class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];
    private HrmEmployee $pers;
    private HrmEmployee $other;
    private HrmDepartment $uretim;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 10]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 10]);

        foreach ([$this->a, $this->b] as $org) {
            app(CurrentOrganization::class)->clear();
            $subscription = Subscription::create(['organization_id' => $org->id]);
            SubscriptionItem::create(['organization_id' => $org->id, 'subscription_id' => $subscription->id, 'product_key' => 'hrm', 'starts_at' => now()->subDay()->toDateString()]);
            app(CurrentOrganization::class)->set($org);
            HrmSetting::create(['modules' => ['personel' => true, 'organizasyon' => true, 'izin' => true, 'devam' => true, 'ise_alim' => true, 'performans' => true, 'egitim' => true, 'rapor' => true, 'entegrasyon' => true], 'features' => []]);
        }

        app(CurrentOrganization::class)->clear();

        foreach ([
            'sahip' => [$this->a, 'owner', 'manager'],
            'ik' => [$this->a, 'member', 'manager'],
            'personel' => [$this->a, 'member', 'staff'],
            'bsahip' => [$this->b, 'owner', 'manager'],
        ] as $key => [$org, $role, $productRole]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role])->fresh();
            ProductAccess::create(['organization_id' => $org->id, 'membership_id' => $this->m[$key]->id, 'product_key' => 'hrm', 'role' => $productRole]);
        }

        $this->as('sahip')->get($this->url('/ik/entegrasyon'))->assertOk();
        $this->as('bsahip')->get($this->url('/ik/entegrasyon', 'firmab'))->assertOk();

        WebhookUrl::$resolver = fn (string $host) => ['93.184.216.34'];

        $this->inA();
        $this->uretim = HrmDepartment::create(['name' => 'Üretim']);
        $satis = HrmDepartment::create(['name' => 'Satış']);
        $this->pers = HrmEmployee::create(['employee_number' => 'P1', 'first_name' => 'Pınar', 'last_name' => 'Personel', 'membership_id' => $this->m['personel']->id, 'department_id' => $this->uretim->id, 'hire_date' => today()->startOfYear()->toDateString()]);
        $this->other = HrmEmployee::create(['employee_number' => 'P2', 'first_name' => 'Oya', 'last_name' => 'Diğer', 'department_id' => $satis->id, 'hire_date' => '2015-03-01']);
    }

    protected function tearDown(): void
    {
        WebhookUrl::$resolver = null;
        Carbon::setTestNow();
        parent::tearDown();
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
        app(CurrentOrganization::class)->set($this->a);
    }

    private function inB(): void
    {
        app(CurrentOrganization::class)->set($this->b);
    }

    private function features(array $f): void
    {
        $this->inA();
        HrmSetting::firstOrFail()->update(['features' => $f]);
    }




    public function test_zamanlayici_hrm_komutlarini_kaydeder(): void
    {
        Artisan::call('schedule:list');
        $out = Artisan::output();

        foreach (['hrm:gorusme-hatirlat', 'hrm:sertifika-hatirlat', 'hrm:rapor-gonder', 'hrm:temizlik'] as $cmd) {
            $this->assertStringContainsString($cmd, $out);
        }
    }

    public function test_temizlik_eski_kayitlari_siler_yarim_dosyayi_bosaltir(): void
    {
        $this->inA();
        $hook = HrmWebhook::create(['name' => 'H', 'url' => 'https://ornek.com/h', 'secret' => 'whsec_x', 'events' => ['personel.olusturuldu']]);
        $old = HrmWebhookDelivery::create(['webhook_id' => $hook->id, 'event' => 'test.ping', 'payload' => ['a' => 1], 'status' => 'success']);
        $new = HrmWebhookDelivery::create(['webhook_id' => $hook->id, 'event' => 'test.ping', 'payload' => ['a' => 1], 'status' => 'success']);
        HrmWebhookDelivery::whereKey($old->id)->update(['created_at' => now()->subDays(31)]);

        $mk = fn (string $status, int $daysAgo) => tap(HrmImport::create(['file_name' => 'x.csv', 'headers' => ['Ad'], 'rows' => [['Ayşe']], 'row_count' => 1, 'status' => $status]),
            fn ($i) => HrmImport::whereKey($i->id)->update(['created_at' => now()->subDays($daysAgo)]));
        $doneOld = $mk('done', 100);
        $doneNew = $mk('done', 10);
        $stale = $mk('uploaded', 8);
        $fresh = $mk('uploaded', 1);

        $this->inB();
        $bHook = HrmWebhook::create(['name' => 'B', 'url' => 'https://ornek.com/b', 'secret' => 'whsec_y', 'events' => ['personel.olusturuldu']]);
        $bOld = HrmWebhookDelivery::create(['webhook_id' => $bHook->id, 'event' => 'test.ping', 'payload' => ['a' => 1], 'status' => 'success']);
        HrmWebhookDelivery::whereKey($bOld->id)->update(['created_at' => now()->subDays(40)]);

        app(CurrentOrganization::class)->clear();   // komut firmasız bağlamdan çalışır (zamanlayıcıdaki gibi)
        app(CurrentOrganization::class)->clear();
        $this->artisan('hrm:temizlik')->assertSuccessful();

        $this->inA();
        $this->assertFalse(HrmWebhookDelivery::whereKey($old->id)->exists());
        $this->assertTrue(HrmWebhookDelivery::whereKey($new->id)->exists());
        $this->assertFalse(HrmImport::whereKey($doneOld->id)->exists());
        $this->assertTrue(HrmImport::whereKey($doneNew->id)->exists());
        $s = HrmImport::findOrFail($stale->id);
        $this->assertSame('discarded', $s->status);
        $this->assertNull($s->rows, 'Yarım kalan dosyanın kişisel verisi silinmeli');
        $this->assertSame('uploaded', HrmImport::findOrFail($fresh->id)->status);
        $this->assertNotNull(HrmImport::findOrFail($fresh->id)->rows);

        $this->inB();
        $this->assertFalse(HrmWebhookDelivery::whereKey($bOld->id)->exists(), 'Temizlik her firma için çalışmalı');
    }
}
