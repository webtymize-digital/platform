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
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Hrm\Jobs\DeliverWebhook;
use Modules\Hrm\Models\HrmApiKey;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Models\HrmSetting;
use Modules\Hrm\Models\HrmWebhook;
use Modules\Hrm\Models\HrmWebhookDelivery;
use Modules\Hrm\Support\WebhookUrl;
use Tests\TestCase;

/** Modül 15 - API ve webhook: anahtar yaşam döngüsü, salt-okunur uç noktalar, kapsam, imzalı teslim, SSRF koruması, A/B izolasyonu. */
class ApiWebhookTest extends TestCase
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



    private function makeKey(array $scopes, bool $contact = false, ?Carbon $expires = null, string $org = 'a'): string
    {
        $org === 'a' ? $this->inA() : $this->inB();
        $token = 'whrm_'.bin2hex(random_bytes(20));
        HrmApiKey::create(['name' => 'Test', 'prefix' => substr($token, 0, 10), 'key_hash' => HrmApiKey::hash($token), 'scopes' => $scopes,
            'include_contact' => $contact, 'expires_at' => $expires]);

        return $token;
    }

    private function api(string $token, string $path, string $sub = 'firmaa')
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson($this->url('/api/hrm/v1'.$path, $sub));
    }

    private function hook(array $events, string $name = 'Muhasebe'): HrmWebhook
    {
        $this->as('ik')->post($this->url('/ik/entegrasyon/webhooklar'), ['name' => $name, 'url' => 'https://ornek.com/hook', 'events' => $events])->assertRedirect();
        $this->inA();

        return HrmWebhook::where('name', $name)->firstOrFail();
    }

    // ── API anahtarları ──

    public function test_anahtar_olusturma_iptal_ve_ozet_saklama(): void
    {
        $r = $this->as('ik')->post($this->url('/ik/entegrasyon/api'), ['name' => 'Bordro', 'scopes' => ['personel', 'izin'], 'ttl_days' => '90'])->assertRedirect();
        $token = session('new_token');
        $this->assertStringStartsWith('whrm_', $token);

        $this->inA();
        $key = HrmApiKey::firstOrFail();
        $this->assertSame(HrmApiKey::hash($token), $key->key_hash);
        $this->assertNotSame($token, $key->key_hash);
        $this->assertStringNotContainsString($token, json_encode($key->getAttributes()));
        $this->assertTrue($key->expires_at->isFuture());

        $this->as('ik')->get($this->url('/ik/entegrasyon/api'))->assertOk()->assertSee($token);   // oluşturma sonrası ilk açılışta bir kez gösterilir
        $page = $this->as('ik')->get($this->url('/ik/entegrasyon/api'))->assertOk();
        $page->assertSee($key->prefix)->assertDontSee($token);   // sonraki açılışlarda gösterilmez

        $this->api($token, '/personel')->assertOk();

        $this->as('ik')->delete($this->url("/ik/entegrasyon/api/{$key->id}"))->assertRedirect();
        $this->api($token, '/personel')->assertStatus(401);
    }

    public function test_anahtar_formu_dogrulamasi_ve_yetki(): void
    {
        $this->as('ik')->post($this->url('/ik/entegrasyon/api'), ['name' => '', 'scopes' => [], 'ttl_days' => '90'])->assertSessionHasErrors(['name', 'scopes']);
        $this->as('ik')->post($this->url('/ik/entegrasyon/api'), ['name' => 'X', 'scopes' => ['maas'], 'ttl_days' => '90'])->assertSessionHasErrors('scopes.0');
        $this->as('personel')->get($this->url('/ik/entegrasyon/api'))->assertForbidden();
        $this->as('personel')->post($this->url('/ik/entegrasyon/api'), ['name' => 'X', 'scopes' => ['personel'], 'ttl_days' => '90'])->assertForbidden();
        $this->as('personel')->get($this->url('/ik/entegrasyon/webhooklar'))->assertForbidden();
    }

    public function test_gecersiz_iptal_ve_suresi_dolmus_anahtar_reddedilir(): void
    {
        $this->api('whrm_yanlis', '/personel')->assertStatus(401);
        $this->getJson($this->url('/api/hrm/v1/personel'))->assertStatus(401);

        $old = $this->makeKey(['personel'], false, now()->subDay());
        $this->api($old, '/personel')->assertStatus(401);

        $ok = $this->makeKey(['personel']);
        $this->api($ok, '/personel')->assertOk();
        $this->inA();
        $k = HrmApiKey::where('key_hash', HrmApiKey::hash($ok))->firstOrFail();
        $this->assertSame(1, $k->request_count);
        $this->assertNotNull($k->last_used_at);
    }

    public function test_anahtar_baska_firmada_calismaz(): void
    {
        $tokenA = $this->makeKey(['personel']);
        $this->api($tokenA, '/personel', 'firmab')->assertStatus(401);
    }

    // ── Uç noktalar ──

    public function test_personel_listesi_kimlik_ve_iletisim_gizliligi(): void
    {
        $this->inA();
        $this->pers->update(['national_id' => '12345678901', 'email' => 'pinar@firma.com', 'phone' => '05001112233']);

        $plain = $this->api($this->makeKey(['personel']), '/personel')->assertOk();
        $plain->assertJsonPath('meta.toplam', 2)->assertJsonPath('data.0.personel_no', 'P1')->assertJsonPath('data.0.departman.ad', 'Üretim');
        $this->assertStringNotContainsString('12345678901', $plain->getContent());
        $this->assertStringNotContainsString('pinar@firma.com', $plain->getContent());
        $this->assertStringNotContainsString('05001112233', $plain->getContent());

        $contact = $this->api($this->makeKey(['personel'], true), '/personel')->assertOk();
        $contact->assertJsonPath('data.0.eposta', 'pinar@firma.com')->assertJsonPath('data.0.telefon', '05001112233');
        $this->assertStringNotContainsString('12345678901', $contact->getContent());
    }

    public function test_personel_suzgec_sayfalama_ve_detay(): void
    {
        $this->inA();
        HrmEmployee::create(['employee_number' => 'P3', 'first_name' => 'Levent', 'last_name' => 'Ayrılan', 'status' => 'left', 'left_at' => today()]);
        $t = $this->makeKey(['personel']);

        $this->api($t, '/personel?durum=ayrildi')->assertOk()->assertJsonPath('meta.toplam', 1)->assertJsonPath('data.0.personel_no', 'P3');
        $this->api($t, '/personel?durum=aktif&sayfa_boyutu=1')->assertOk()->assertJsonPath('meta.son_sayfa', 2)->assertJsonCount(1, 'data');
        $this->api($t, '/personel/'.$this->pers->id)->assertOk()->assertJsonPath('data.ad', 'Pınar');

        $this->inB();
        $b = HrmEmployee::create(['employee_number' => 'B1', 'first_name' => 'Burak', 'last_name' => 'B']);
        $this->api($t, "/personel/{$b->id}")->assertNotFound();
    }

    public function test_kapsam_disi_veri_yasak(): void
    {
        $t = $this->makeKey(['departman']);
        $this->api($t, '/departmanlar')->assertOk()->assertJsonPath('meta.toplam', 2);
        $this->api($t, '/personel')->assertForbidden();
        $this->api($t, '/izinler')->assertForbidden();
        $this->api($t, '/devam?ay='.now()->format('Y-m'))->assertForbidden();
        $this->api($t, '/rapor')->assertForbidden();
        $this->api($t, '/pozisyonlar')->assertForbidden();
    }

    public function test_izin_ve_devam_uc_noktalari(): void
    {
        $this->inA();
        $type = HrmLeaveType::create(['name' => 'Yıllık Test', 'accrual' => 'fixed', 'annual_days' => 14, 'is_paid' => true, 'is_active' => true]);
        $y = now()->year;
        HrmLeaveRequest::create(['employee_id' => $this->pers->id, 'leave_type_id' => $type->id, 'start_date' => "{$y}-03-10", 'end_date' => "{$y}-03-12", 'days' => 3, 'status' => 'approved', 'reason' => 'GİZLİ-NEDEN']);
        HrmLeaveRequest::create(['employee_id' => $this->other->id, 'leave_type_id' => $type->id, 'start_date' => "{$y}-04-10", 'end_date' => "{$y}-04-10", 'days' => 1, 'status' => 'pending']);
        $t = $this->makeKey(['izin', 'devam']);

        $all = $this->api($t, '/izinler')->assertOk();
        $all->assertJsonPath('meta.toplam', 2);
        $this->assertStringNotContainsString('GİZLİ-NEDEN', $all->getContent(), 'İzin nedeni API’de olmamalı');
        $this->api($t, '/izinler?durum=approved')->assertOk()->assertJsonPath('meta.toplam', 1)->assertJsonPath('data.0.izin_turu.ad', 'Yıllık Test');
        $this->api($t, '/izinler?personel_id='.$this->other->id)->assertOk()->assertJsonPath('meta.toplam', 1);

        $this->api($t, '/devam')->assertStatus(422);
        $this->api($t, '/devam?ay=2026-13')->assertStatus(422);
        $d = $this->api($t, '/devam?ay='.now()->format('Y-m'))->assertOk();
        $d->assertJsonPath('meta.toplam', 2)->assertJsonStructure(['data' => [['personel_id', 'personel_no', 'beklenen_dakika', 'calisilan_dakika', 'gec_kalma_dakika', 'fazla_mesai_dakika', 'devamsiz_gun']]]);

        $this->features([]);
        $this->inA();
        HrmSetting::firstOrFail()->update(['modules' => ['personel' => true, 'entegrasyon' => true]]);
        $this->api($t, '/izinler')->assertNotFound();
        $this->api($t, '/devam?ay='.now()->format('Y-m'))->assertNotFound();
    }

    public function test_rapor_ucu_yetki_kapsaminda_calisir(): void
    {
        $t = $this->makeKey(['rapor']);

        $list = $this->api($t, '/rapor')->assertOk();
        $list->assertJsonPath('data.personel.ad', 'Personel');
        $this->assertArrayNotHasKey('review_score', $list->json('data.performans.olculer') ?? [], 'Değerlendirme puanı API’de olmamalı');

        $r = $this->api($t, '/rapor/personel?olcu=active&grup=department')->assertOk();
        $this->assertEqualsCanonicalizing(['Satış', 'Üretim'], array_column($r->json('data.satirlar'), 'etiket'));

        $this->api($t, '/rapor/personel?olcu=yok&grup=department')->assertStatus(422);
        $this->api($t, '/rapor/performans?olcu=review_score&grup=department')->assertStatus(422);
        $this->api($t, '/rapor/bilinmeyen?olcu=active')->assertNotFound();
        $this->api($t, '/rapor/personel?olcu=active&baslangic=2020-01-01&bitis=2026-01-01')->assertStatus(422);
    }

    public function test_api_ozelligi_kapaliyken_calismaz(): void
    {
        $t = $this->makeKey(['personel']);
        $this->features(['entegrasyon.api' => false]);
        $this->api($t, '/personel')->assertForbidden();
        $this->as('ik')->get($this->url('/ik/entegrasyon/api'))->assertNotFound();
        $this->as('ik')->get($this->url('/ik/entegrasyon/webhooklar'))->assertNotFound();
    }

    // ── Webhook ──

    public function test_webhook_adres_guvenligi_ve_olusturma(): void
    {
        foreach (['http://ornek.com/h', 'https://localhost/h', 'https://10.0.0.5/h', 'https://127.0.0.1/h', 'https://ornek.com:8443/h', 'https://kullanici:parola@ornek.com/h', 'https://sunucu.internal/h', 'ftp://ornek.com'] as $bad) {
            $this->as('ik')->post($this->url('/ik/entegrasyon/webhooklar'), ['name' => 'X', 'url' => $bad, 'events' => ['personel.olusturuldu']])->assertSessionHasErrors('url');
        }
        $this->inA();
        $this->assertSame(0, HrmWebhook::count());

        $this->as('ik')->post($this->url('/ik/entegrasyon/webhooklar'), ['name' => 'X', 'url' => 'https://ornek.com/h', 'events' => []])->assertSessionHasErrors('events');
        $this->as('ik')->post($this->url('/ik/entegrasyon/webhooklar'), ['name' => 'X', 'url' => 'https://ornek.com/h', 'events' => ['maas.degisti']])->assertSessionHasErrors('events.0');

        $hook = $this->hook(['personel.olusturuldu']);
        $secret = session('new_secret');
        $this->assertStringStartsWith('whsec_', $secret);
        $this->assertSame($secret, $hook->secret);
        $raw = DB::table('hrm_webhooks')->where('id', $hook->id)->value('secret');
        $this->assertStringNotContainsString($secret, (string) $raw, 'İmza anahtarı veritabanında şifreli olmalı');
    }

    public function test_olaylar_imzali_teslim_edilir(): void
    {
        Http::fake(['*' => Http::response('tamam', 200)]);
        $hook = $this->hook(['personel.olusturuldu', 'personel.ayrildi', 'izin.talep_edildi', 'izin.onaylandi']);

        $this->inA();
        $e = HrmEmployee::create(['employee_number' => 'P50', 'first_name' => 'Yeni', 'last_name' => 'Kişi', 'national_id' => '11122233344']);
        $this->assertSame(1, HrmWebhookDelivery::where('event', 'personel.olusturuldu')->where('status', 'success')->count());

        Http::assertSent(function (HttpRequest $req) use ($hook) {
            $ts = $req->header('X-Webtymize-Timestamp')[0] ?? '';
            $expected = 'sha256='.hash_hmac('sha256', $ts.'.'.$req->body(), $hook->secret);

            return $req->url() === 'https://ornek.com/hook'
                && hash_equals($expected, $req->header('X-Webtymize-Signature')[0] ?? '')
                && ($req->header('X-Webtymize-Event')[0] ?? '') === 'personel.olusturuldu'
                && json_decode($req->body(), true)['data']['personel_no'] === 'P50'
                && ! str_contains($req->body(), '11122233344');
        });

        $e->update(['status' => 'left', 'left_at' => today()]);
        $this->assertSame(1, HrmWebhookDelivery::where('event', 'personel.ayrildi')->count());
        $this->assertSame(0, HrmWebhookDelivery::where('event', 'personel.guncellendi')->count(), 'Abone olunmayan olay teslim kaydı oluşturmamalı');

        $type = HrmLeaveType::create(['name' => 'Test', 'accrual' => 'fixed', 'annual_days' => 14, 'is_paid' => true, 'is_active' => true]);
        $l = HrmLeaveRequest::create(['employee_id' => $this->pers->id, 'leave_type_id' => $type->id, 'start_date' => '2026-05-04', 'end_date' => '2026-05-05', 'days' => 2, 'status' => 'pending', 'reason' => 'GİZLİ']);
        $l->update(['status' => 'approved']);
        $l->update(['status' => 'rejected']);   // abone olunmayan olay
        $this->assertSame(1, HrmWebhookDelivery::where('event', 'izin.talep_edildi')->count());
        $this->assertSame(1, HrmWebhookDelivery::where('event', 'izin.onaylandi')->count());
        $this->assertSame(0, HrmWebhookDelivery::where('event', 'izin.reddedildi')->count());
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->body(), 'GİZLİ'));
    }

    public function test_basarisiz_teslim_yeniden_denenir_sonunda_hata_olur_ve_webhook_durur(): void
    {
        Http::fake(['*' => Http::response('hata', 500)]);
        $hook = $this->hook(['personel.olusturuldu']);

        $this->inA();
        HrmEmployee::create(['employee_number' => 'P60', 'first_name' => 'A', 'last_name' => 'B']);
        $d = HrmWebhookDelivery::firstOrFail();
        $this->assertSame('pending', $d->status);
        $this->assertSame(1, $d->attempts);
        $this->assertSame(500, $d->response_code);

        foreach (range(1, 4) as $i) {
            DeliverWebhook::dispatchSync($d->id);
        }
        $d->refresh();
        $this->assertSame('failed', $d->status);
        $this->assertSame(5, $d->attempts);
        $this->assertSame(1, $hook->fresh()->failure_streak);

        $hook->update(['failure_streak' => HrmWebhook::MAX_FAILURES - 1]);
        $d2 = HrmWebhookDelivery::create(['webhook_id' => $hook->id, 'event' => 'personel.olusturuldu', 'payload' => ['event' => 'x'], 'attempts' => 4]);
        DeliverWebhook::dispatchSync($d2->id);
        $this->assertFalse($hook->fresh()->is_active);
        $this->assertNotNull($hook->fresh()->disabled_reason);
    }

    public function test_ic_ag_adresine_istek_atilmaz(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $hook = $this->hook(['personel.olusturuldu']);
        WebhookUrl::$resolver = fn (string $host) => ['10.0.0.5'];

        $this->inA();
        HrmEmployee::create(['employee_number' => 'P70', 'first_name' => 'A', 'last_name' => 'B']);

        Http::assertNothingSent();
        $d = HrmWebhookDelivery::firstOrFail();
        $this->assertSame('pending', $d->status);
        $this->assertStringContainsString('genel internet dışında', $d->error);
    }

    public function test_test_gonderimi_durdurma_ve_silme(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $hook = $this->hook(['personel.olusturuldu']);

        $this->as('ik')->post($this->url("/ik/entegrasyon/webhooklar/{$hook->id}/test"))->assertRedirect();
        $this->inA();
        $this->assertSame(1, HrmWebhookDelivery::where('event', 'test.ping')->where('status', 'success')->count());

        $this->as('ik')->put($this->url("/ik/entegrasyon/webhooklar/{$hook->id}/durum"))->assertRedirect();
        $this->inA();
        $this->assertFalse($hook->fresh()->is_active);
        HrmEmployee::create(['employee_number' => 'P80', 'first_name' => 'A', 'last_name' => 'B']);
        $this->assertSame(0, HrmWebhookDelivery::where('event', 'personel.olusturuldu')->count(), 'Durdurulan webhook olay almamalı');

        $this->as('ik')->put($this->url("/ik/entegrasyon/webhooklar/{$hook->id}/durum"))->assertRedirect();
        $this->inA();
        $this->assertTrue($hook->fresh()->is_active);

        $this->as('ik')->delete($this->url("/ik/entegrasyon/webhooklar/{$hook->id}"))->assertRedirect();
        $this->inA();
        $this->assertSame(0, HrmWebhook::count());
        $this->assertSame(0, HrmWebhookDelivery::count(), 'Teslim kayıtları webhook ile birlikte silinir');
    }

    public function test_webhook_firma_izolasyonu(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $hook = $this->hook(['personel.olusturuldu']);

        $this->inB();
        HrmEmployee::create(['employee_number' => 'B9', 'first_name' => 'Burak', 'last_name' => 'B']);
        $this->inA();
        $this->assertSame(0, HrmWebhookDelivery::count(), 'B firmasındaki olay A’nın webhook’una gitmemeli');
        Http::assertNothingSent();

        $this->as('bsahip')->put($this->url("/ik/entegrasyon/webhooklar/{$hook->id}/durum", 'firmab'))->assertNotFound();
        $this->as('bsahip')->post($this->url("/ik/entegrasyon/webhooklar/{$hook->id}/test", 'firmab'))->assertNotFound();
        $this->as('bsahip')->delete($this->url("/ik/entegrasyon/webhooklar/{$hook->id}", 'firmab'))->assertNotFound();

        $keyA = $this->makeKey(['personel']);
        $this->inA();
        $id = HrmApiKey::firstOrFail()->id;
        $this->as('bsahip')->delete($this->url("/ik/entegrasyon/api/{$id}", 'firmab'))->assertNotFound();
        $this->api($keyA, '/personel')->assertOk();
    }
}
