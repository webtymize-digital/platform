<?php

namespace Tests\Feature\Core;

use App\Admin\Models\AdminUser;
use App\Core\Audit\Models\AuditLog;
use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Tenancy\DatabaseContext;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 5]);

        foreach ([['sahip', $this->a, 'owner'], ['uye', $this->a, 'member'], ['bsahip', $this->b, 'owner']] as [$key, $org, $role]) {
            $this->u[$key] = User::create(['name' => ucfirst($key).' Kişi', 'email' => $key.'@test.com', 'password' => 'gizli-sifre']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role]);
        }

        AuditLog::create(['organization_id' => $this->b->id, 'actor_type' => 'user', 'actor_name' => 'B Kişi', 'action' => 'auth.login', 'description' => 'B firmasının gizli kaydı']);
    }

    private function a(string $path): string
    {
        return 'http://firmaa.'.config('platform.domain').$path;
    }

    private function loginAs(string $key)
    {
        return $this->actingAs($this->u[$key], 'web')->withSession([LoginController::SESSION_KEY => $this->m[$key]->organization_id]);
    }

    public function test_giris_ve_hatali_giris_kaydedilir(): void
    {
        $this->post($this->a('/giris'), ['email' => 'sahip@test.com', 'password' => 'yanlis']);
        $this->post($this->a('/giris'), ['email' => 'sahip@test.com', 'password' => 'gizli-sifre']);

        $this->assertDatabaseHas('audit_logs', ['organization_id' => $this->a->id, 'action' => 'auth.failed', 'actor_id' => null]);
        $this->assertDatabaseHas('audit_logs', ['organization_id' => $this->a->id, 'action' => 'auth.login', 'actor_id' => $this->u['sahip']->id, 'actor_name' => 'Sahip Kişi']);
    }

    public function test_rol_degisikligi_aciklamasiyla_kaydedilir(): void
    {
        $this->loginAs('sahip')->put($this->a('/kullanicilar/'.$this->m['uye']->id.'/rol'), ['role' => 'admin']);

        $log = AuditLog::where('action', 'member.role_changed')->firstOrFail();
        $this->assertSame($this->a->id, $log->organization_id);
        $this->assertStringContainsString('Üye → Yönetici', $log->description);
    }

    public function test_sahip_kendi_firmasinin_kayitlarini_gorur_baskasininkini_gormez(): void
    {
        $this->loginAs('sahip')->put($this->a('/kullanicilar/'.$this->m['uye']->id.'/rol'), ['role' => 'admin']);

        $this->loginAs('sahip')->get($this->a('/islem-kayitlari'))
            ->assertOk()
            ->assertSee('Üye → Yönetici')
            ->assertDontSee('B firmasının gizli kaydı');
    }

    public function test_uye_islem_kayitlarini_goremez(): void
    {
        $this->loginAs('uye')->get($this->a('/islem-kayitlari'))->assertForbidden();
    }

    public function test_panel_islemleri_firmaya_gorunmez_panelde_gorunur(): void
    {
        $admin = AdminUser::create(['name' => 'Panel Yöneticisi', 'email' => 'y@webtymize.test', 'password' => 'cok-gizli-sifre']);

        $this->actingAs($admin, 'admin')->put('http://panel.'.config('platform.domain').'/firmalar/'.$this->a->id, [
            'name' => 'Firma A Yeni', 'subdomain' => 'firmaa', 'user_capacity' => 7, 'status' => 'active',
        ]);

        $log = AuditLog::where('action', 'organization.updated')->firstOrFail();
        $this->assertNull($log->organization_id);
        $this->assertSame('admin', $log->actor_type);

        $this->get('http://panel.'.config('platform.domain').'/islem-kayitlari')
            ->assertOk()->assertSee('Firma A Yeni firmasını güncelledi')->assertSee('B firmasının gizli kaydı');

        $this->loginAs('sahip')->get($this->a('/islem-kayitlari'))->assertDontSee('firmasını güncelledi');
    }

    public function test_kayitlar_degistirilemez_ve_silinemez(): void
    {
        $log = AuditLog::firstOrFail();

        $this->expectException(\LogicException::class);
        $log->update(['description' => 'değiştirildi']);
    }

    public function test_veritabaninda_firma_rolu_kayit_degistiremez_ve_silemez(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL gerektirir.');
        }

        $db = app(DatabaseContext::class);
        $db->enter($this->b->id);
        try {
            foreach (["UPDATE audit_logs SET description = 'x'", 'DELETE FROM audit_logs'] as $sql) {
                try {
                    DB::transaction(fn () => DB::statement($sql));
                    $this->fail('Kayıt değiştirilebildi: '.$sql);
                } catch (QueryException $e) {
                    $this->assertStringContainsString('permission denied', $e->getMessage());
                }
            }
        } finally {
            $db->leave();
        }

        $this->assertSame('B firmasının gizli kaydı', AuditLog::firstOrFail()->description);
    }
}
