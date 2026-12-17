<?php

namespace Tests\Feature\Core;

use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Tenancy\CurrentOrganization;
use App\Core\Tenancy\DatabaseContext;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * A/B izolasyon testleri: Firma A'nın bağlamında Firma B'nin verisi
 * ne uygulama katmanında ne de veritabanı katmanında görülebilmeli.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private User $ayse;
    private User $burak;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa']);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab']);
        $this->ayse = User::create(['name' => 'Ayşe', 'email' => 'ayse@test.com', 'password' => 'x']);
        $this->burak = User::create(['name' => 'Burak', 'email' => 'burak@test.com', 'password' => 'x']);

        // Hazırlık firma bağlamı dışında yapılır, bu yüzden organization_id açıkça verilir
        Membership::create(['organization_id' => $this->a->id, 'user_id' => $this->ayse->id, 'role' => 'owner']);
        Membership::create(['organization_id' => $this->b->id, 'user_id' => $this->burak->id, 'role' => 'owner']);
    }

    // ── 1. katman: global scope ──

    public function test_global_scope_yalnizca_aktif_firmanin_kayitlarini_getirir(): void
    {
        app(CurrentOrganization::class)->set($this->a);

        $this->assertSame([$this->a->id], Membership::pluck('organization_id')->unique()->values()->all());
        $this->assertNull(Membership::where('user_id', $this->burak->id)->first());
        $this->assertNull(Membership::find(Membership::withoutGlobalScopes()->where('organization_id', $this->b->id)->value('id')));
    }

    public function test_yeni_kayit_otomatik_olarak_aktif_firmaya_yazilir(): void
    {
        app(CurrentOrganization::class)->set($this->a);

        $membership = Membership::create(['user_id' => $this->burak->id, 'role' => 'member']);

        $this->assertSame($this->a->id, $membership->organization_id);
    }

    public function test_aktif_firma_disindaki_firmaya_kayit_yazilamaz(): void
    {
        app(CurrentOrganization::class)->set($this->a);

        $this->expectException(RuntimeException::class);
        Membership::create(['organization_id' => $this->b->id, 'user_id' => $this->ayse->id, 'role' => 'member']);
    }

    public function test_firma_baglami_olmadan_kayit_olusturulamaz(): void
    {
        $this->expectException(RuntimeException::class);
        Membership::create(['user_id' => $this->ayse->id, 'role' => 'member']);
    }

    // ── 3. katman: PostgreSQL RLS (global scope atlansa bile) ──

    public function test_rls_ham_sorguda_bile_baska_firmanin_satirlarini_gizler(): void
    {
        $this->requiresPostgres();
        $db = app(DatabaseContext::class);

        $db->enter($this->a->id);
        try {
            // Eloquent ve global scope yok: doğrudan SQL
            $ids = array_map(fn ($r) => (int) $r->organization_id, DB::select('SELECT organization_id FROM memberships'));
        } finally {
            $db->leave();
        }

        $this->assertSame([$this->a->id], array_values(array_unique($ids)));
    }

    public function test_rls_baska_firmaya_satir_eklemeyi_engeller(): void
    {
        $this->requiresPostgres();
        $db = app(DatabaseContext::class);

        $db->enter($this->a->id);
        try {
            DB::transaction(fn () => DB::insert(
                'INSERT INTO memberships (organization_id, user_id, role, status, created_at, updated_at) VALUES (?, ?, ?, ?, now(), now())',
                [$this->b->id, $this->ayse->id, 'member', 'active'],
            ));
            $this->fail('B firmasına satır eklenebildi.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('row-level security', $e->getMessage());
        } finally {
            $db->leave();
        }
    }

    public function test_rls_baska_firmanin_satirini_guncelleyemez(): void
    {
        $this->requiresPostgres();
        $db = app(DatabaseContext::class);

        $db->enter($this->a->id);
        try {
            $affected = DB::update("UPDATE memberships SET role = 'member' WHERE organization_id = ?", [$this->b->id]);
        } finally {
            $db->leave();
        }

        $this->assertSame(0, $affected);
        $this->assertSame('owner', Membership::withoutGlobalScopes()->where('user_id', $this->burak->id)->value('role'));
    }

    public function test_rls_firma_bilgisi_yoksa_hicbir_satir_gorunmez(): void
    {
        $this->requiresPostgres();

        DB::statement('SET ROLE "'.config('platform.tenant_db_role').'"');
        try {
            $count = (int) DB::selectOne('SELECT count(*) AS c FROM memberships')->c;
        } finally {
            DB::statement('RESET ROLE');
        }

        $this->assertSame(0, $count);
    }

    // ── Uçtan uca: web isteği ──

    public function test_web_isteginde_veritabani_firmaya_kilitlenir_ve_istek_sonunda_birakilir(): void
    {
        $this->requiresPostgres();

        $this->get('http://firmaa.'.config('platform.domain').'/giris')->assertOk();

        // İstek bitti: oturum yeniden normal kullanıcıya dönmüş olmalı
        $this->assertNotSame(config('platform.tenant_db_role'), DB::selectOne('SELECT current_user AS u')->u);
        $this->assertSame('', (string) DB::selectOne("SELECT current_setting('app.organization_id', true) AS v")->v);
    }

    private function requiresPostgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('RLS testleri PostgreSQL gerektirir (phpunit.xml ayarına bakın).');
        }
    }
}
