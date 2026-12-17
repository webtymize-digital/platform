<?php

namespace Tests\Feature\Core;

use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Tenancy\CurrentOrganization;
use App\Core\Tenancy\Jobs\OrganizationJob;
use App\Core\Tenancy\OrganizationRunner;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class TenantJobsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;

    protected function setUp(): void
    {
        parent::setUp();
        FirmaRaporuIsi::$runs = [];

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 5]);

        foreach ([[$this->a, 'a1'], [$this->a, 'a2'], [$this->b, 'b1']] as [$org, $key]) {
            $user = User::create(['name' => $key, 'email' => $key.'@test.com', 'password' => 'x']);
            Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'role' => 'member']);
        }
    }

    // ── Kuyruk işleri ──

    public function test_is_olusturuldugu_firmanin_baglaminda_calisir(): void
    {
        app(CurrentOrganization::class)->set($this->a);
        $job = new FirmaRaporuIsi;
        app(CurrentOrganization::class)->clear();

        dispatch($job); // testlerde kuyruk "sync": hemen, gerçek kuyruktaki gibi çalışır

        $run = FirmaRaporuIsi::$runs[0];
        $this->assertSame($this->a->id, $run['organization']);
        $this->assertSame(2, $run['eloquent']);     // global scope: yalnızca A'nın 2 üyesi

        if (DB::getDriverName() === 'pgsql') {
            $this->assertSame(2, $run['raw_sql']);  // RLS: ham SQL'de bile yalnızca A
        }
    }

    public function test_is_bittikten_sonra_baglam_temizlenir(): void
    {
        dispatch(FirmaRaporuIsi::for($this->b->id));

        $this->assertSame(1, FirmaRaporuIsi::$runs[0]['eloquent']);
        $this->assertFalse(app(CurrentOrganization::class)->check());

        if (DB::getDriverName() === 'pgsql') {
            $this->assertNotSame(config('platform.tenant_db_role'), DB::selectOne('SELECT current_user AS u')->u);
        }
    }

    public function test_firmasiz_is_olusturulamaz(): void
    {
        $this->expectException(RuntimeException::class);
        new FirmaRaporuIsi;
    }

    public function test_askidaki_firmanin_isi_calismaz(): void
    {
        $this->a->update(['status' => Organization::STATUS_SUSPENDED]);

        dispatch(FirmaRaporuIsi::for($this->a->id));

        $this->assertSame([], FirmaRaporuIsi::$runs);
    }

    // ── Zamanlanmış görevler ──

    public function test_gorev_her_aktif_firmada_kendi_baglaminda_calisir(): void
    {
        Organization::create(['name' => 'Askıda', 'subdomain' => 'askida', 'user_capacity' => 5, 'status' => 'suspended']);
        $seen = [];

        app(OrganizationRunner::class)->forEachActive(function (Organization $org) use (&$seen) {
            $seen[$org->subdomain] = Membership::count();
        });

        $this->assertSame(['firmaa' => 2, 'firmab' => 1], $seen);
        $this->assertFalse(app(CurrentOrganization::class)->check());
    }

    public function test_bir_firmadaki_hata_digerlerini_durdurmaz(): void
    {
        $seen = [];

        $errors = app(OrganizationRunner::class)->forEachActive(function (Organization $org) use (&$seen) {
            if ($org->subdomain === 'firmaa') {
                throw new RuntimeException('A firmasında hata');
            }
            $seen[] = $org->subdomain;
        });

        $this->assertSame(['firmab'], $seen);
        $this->assertArrayHasKey($this->a->id, $errors);
        $this->assertFalse(app(CurrentOrganization::class)->check());
    }
}

/** Test için örnek firma işi: çalıştığı anda hangi veriyi gördüğünü kaydeder. */
class FirmaRaporuIsi implements ShouldQueue
{
    use OrganizationJob, Queueable;

    public static array $runs = [];

    public function __construct(?int $organizationId = null)
    {
        $this->captureOrganization($organizationId);
    }

    public static function for(int $organizationId): self
    {
        return new self($organizationId);
    }

    public function handle(CurrentOrganization $current): void
    {
        self::$runs[] = [
            'organization' => $current->id(),
            'eloquent' => Membership::count(),
            'raw_sql' => DB::getDriverName() === 'pgsql' ? (int) DB::selectOne('SELECT count(*) AS c FROM memberships')->c : null,
        ];
    }
}
