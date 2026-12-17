<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\InvitationService;
use App\Core\Memberships\Mail\InvitationMail;
use App\Core\Memberships\Models\Membership;
use App\Core\Notifications\Messages\RoleChanged;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 5]);

        foreach (['sahip', 'uye'] as $key) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'x']);
        }
        $this->m['sahip'] = Membership::create(['organization_id' => $this->a->id, 'user_id' => $this->u['sahip']->id, 'role' => 'owner']);
        $this->m['uye'] = Membership::create(['organization_id' => $this->a->id, 'user_id' => $this->u['uye']->id, 'role' => 'member']);
        // Üye B firmasında da var ve orada sahip
        $this->m['uyeB'] = Membership::create(['organization_id' => $this->b->id, 'user_id' => $this->u['uye']->id, 'role' => 'owner']);

        $subscription = Subscription::create(['organization_id' => $this->a->id]);
        SubscriptionItem::create(['organization_id' => $this->a->id, 'subscription_id' => $subscription->id, 'product_key' => 'crm', 'starts_at' => now()->subDay()->toDateString()]);
    }

    private function loginAs(string $key, Organization $org)
    {
        return $this->actingAs($this->u[$key], 'web')->withSession([LoginController::SESSION_KEY => $org->id]);
    }

    private function url(Organization $org, string $path): string
    {
        return 'http://'.$org->subdomain.'.'.config('platform.domain').$path;
    }

    private function notificationsOf(string $key)
    {
        return DB::table('notifications')->where('notifiable_id', $this->u[$key]->id)->get();
    }

    public function test_rol_degisince_uyeye_bildirim_ve_eposta_gider(): void
    {
        Notification::fake();

        $this->loginAs('sahip', $this->a)->put($this->url($this->a, '/kullanicilar/'.$this->m['uye']->id.'/rol'), ['role' => 'admin']);

        Notification::assertSentTo($this->u['uye'], RoleChanged::class, function ($n, $channels) {
            return in_array('mail', $channels, true) && $n->organizationId === $this->a->id;
        });
    }

    public function test_bildirim_firmaya_bagli_kaydedilir(): void
    {
        $this->loginAs('sahip', $this->a)->put($this->url($this->a, '/kullanicilar/'.$this->m['uye']->id.'/rol'), ['role' => 'admin']);

        $rows = $this->notificationsOf('uye');
        $this->assertCount(1, $rows);
        $this->assertSame($this->a->id, (int) $rows[0]->organization_id);
        $this->assertStringContainsString('Yönetici', json_decode($rows[0]->data, true)['body']);
    }

    public function test_urun_erisimi_degisince_bildirim_gider(): void
    {
        $this->loginAs('sahip', $this->a)->put($this->url($this->a, '/kullanicilar/'.$this->m['uye']->id.'/urunler'), ['access' => ['crm' => 'staff']]);

        $data = json_decode($this->notificationsOf('uye')->first()->data, true);
        $this->assertSame('Ürün erişiminiz güncellendi', $data['title']);
        $this->assertStringContainsString('CRM', $data['body']);
    }

    public function test_bildirimler_yalnizca_kendi_firmasinda_gorunur_ve_sayilir(): void
    {
        // A'da rol değişikliği bildirimi
        $this->loginAs('sahip', $this->a)->put($this->url($this->a, '/kullanicilar/'.$this->m['uye']->id.'/rol'), ['role' => 'admin']);

        $this->loginAs('uye', $this->a)->get($this->url($this->a, '/bildirimler'))->assertOk()->assertSee('Rolünüz değişti');
        $this->loginAs('uye', $this->a)->get($this->url($this->a, '/'))->assertOk()->assertSee('🔔', false);

        // Aynı kişi B'ye girdiğinde A'nın bildirimini görmez
        $this->loginAs('uye', $this->b)->get($this->url($this->b, '/bildirimler'))->assertOk()
            ->assertDontSee('Rolünüz değişti')->assertSee('Bildiriminiz yok');
    }

    public function test_bildirim_acilinca_okundu_olur_ve_firma_ici_adrese_gider(): void
    {
        $this->loginAs('sahip', $this->a)->put($this->url($this->a, '/kullanicilar/'.$this->m['uye']->id.'/rol'), ['role' => 'admin']);
        $id = $this->notificationsOf('uye')->first()->id;

        $this->loginAs('uye', $this->a)->get($this->url($this->a, '/bildirimler/'.$id))->assertRedirect($this->url($this->a, ''));
        $this->assertNotNull($this->notificationsOf('uye')->first()->read_at);
    }

    public function test_baskasinin_bildirimi_acilamaz(): void
    {
        $this->loginAs('sahip', $this->a)->put($this->url($this->a, '/kullanicilar/'.$this->m['uye']->id.'/rol'), ['role' => 'admin']);
        $id = $this->notificationsOf('uye')->first()->id;

        $this->loginAs('sahip', $this->a)->get($this->url($this->a, '/bildirimler/'.$id))->assertNotFound();
        // Kendi bildirimi ama başka firmanın adresinden
        $this->loginAs('uye', $this->b)->get($this->url($this->b, '/bildirimler/'.$id))->assertNotFound();

        $this->assertNull($this->notificationsOf('uye')->first()->read_at);
    }

    public function test_tumunu_okundu_isaretle(): void
    {
        $this->loginAs('sahip', $this->a)->put($this->url($this->a, '/kullanicilar/'.$this->m['uye']->id.'/rol'), ['role' => 'admin']);
        $this->loginAs('sahip', $this->a)->put($this->url($this->a, '/kullanicilar/'.$this->m['uye']->id.'/rol'), ['role' => 'member']);

        $this->loginAs('uye', $this->a)->post($this->url($this->a, '/bildirimler/okundu'))->assertRedirect();

        $this->assertSame(0, $this->notificationsOf('uye')->whereNull('read_at')->count());
    }

    public function test_davet_kabul_edilince_daveti_gonderene_bildirim_gider(): void
    {
        Mail::fake();
        app(InvitationService::class)->invite($this->a, 'yeni@test.com', 'member', ['invited_by_user_id' => $this->u['sahip']->id]);
        $path = parse_url(Mail::sent(InvitationMail::class)->last()->url, PHP_URL_PATH);

        $this->post($this->url($this->a, $path), ['name' => 'Yeni Kişi', 'password' => 'guclu-bir-sifre', 'password_confirmation' => 'guclu-bir-sifre']);

        $data = json_decode($this->notificationsOf('sahip')->first()->data, true);
        $this->assertSame('Davetiniz kabul edildi', $data['title']);
        $this->assertSame('/kullanicilar', $data['url']);
    }
}
