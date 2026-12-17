<?php

namespace Tests\Feature\Core;

use App\Core\Authentication\Http\LoginController;
use App\Core\Files\FileStorage;
use App\Core\Files\Models\StoredFile;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Tenancy\CurrentOrganization;
use App\Core\Tenancy\OrganizationScope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FileTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;
    private Organization $b;
    private array $u = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->a = Organization::create(['name' => 'Firma A', 'subdomain' => 'firmaa', 'user_capacity' => 5]);
        $this->b = Organization::create(['name' => 'Firma B', 'subdomain' => 'firmab', 'user_capacity' => 5]);

        foreach ([['sahip', $this->a, 'owner'], ['uye1', $this->a, 'member'], ['uye2', $this->a, 'member'], ['bsahip', $this->b, 'owner']] as [$key, $org, $role]) {
            $this->u[$key] = User::create(['name' => ucfirst($key), 'email' => $key.'@test.com', 'password' => 'x']);
            $this->m[$key] = Membership::create(['organization_id' => $org->id, 'user_id' => $this->u[$key]->id, 'role' => $role]);
        }
    }

    /** Dosyayı, verilen kullanıcı o firmadaymış gibi servis üzerinden yükler. */
    private function upload(string $key, UploadedFile $file): StoredFile
    {
        $org = $this->m[$key]->organization_id === $this->a->id ? $this->a : $this->b;
        $current = app(CurrentOrganization::class);
        $current->set($org);
        $this->actingAs($this->u[$key], 'web');

        try {
            return app(FileStorage::class)->store($file);
        } finally {
            $current->clear();
        }
    }

    private function loginAs(string $key)
    {
        return $this->actingAs($this->u[$key], 'web')->withSession([LoginController::SESSION_KEY => $this->m[$key]->organization_id]);
    }

    private function a(string $path): string
    {
        return 'http://firmaa.'.config('platform.domain').$path;
    }

    public function test_dosya_firmanin_klasorune_rastgele_adla_kaydedilir(): void
    {
        $file = $this->upload('uye1', UploadedFile::fake()->create('Teklif "2027".pdf', 120, 'application/pdf'));

        $this->assertSame($this->a->id, $file->organization_id);
        $this->assertStringStartsWith('organizations/'.$this->a->id.'/files/', $file->path);
        $this->assertStringNotContainsString('Teklif', $file->path);
        $this->assertSame('Teklif 2027.pdf', $file->original_name);
        $this->assertSame($this->u['uye1']->id, $file->uploaded_by_user_id);
        Storage::disk('local')->assertExists($file->path);
    }

    public function test_tehlikeli_dosya_turleri_reddedilir(): void
    {
        foreach ([['sayfa.html', 'text/html'], ['logo.svg', 'image/svg+xml'], ['betik.php', 'text/x-php'], ['kurulum.exe', 'application/x-msdownload']] as [$name, $mime]) {
            try {
                $this->upload('uye1', UploadedFile::fake()->create($name, 5, $mime));
                $this->fail($name.' yüklenebildi.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, StoredFile::withoutGlobalScope(OrganizationScope::class)->count());
    }

    public function test_cok_buyuk_dosya_reddedilir(): void
    {
        $this->expectException(ValidationException::class);
        $this->upload('uye1', UploadedFile::fake()->create('buyuk.pdf', FileStorage::MAX_KB + 1, 'application/pdf'));
    }

    public function test_yukleyen_ve_sahip_indirebilir_diger_uye_indiremez(): void
    {
        $file = $this->upload('uye1', UploadedFile::fake()->create('rapor.pdf', 50, 'application/pdf'));

        $this->loginAs('uye1')->get($this->a('/dosyalar/'.$file->id.'/indir'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('rapor.pdf');

        $this->loginAs('sahip')->get($this->a('/dosyalar/'.$file->id.'/indir'))->assertOk();
        $this->loginAs('uye2')->get($this->a('/dosyalar/'.$file->id.'/indir'))->assertForbidden();
    }

    public function test_baska_firmanin_dosyasi_bulunamaz(): void
    {
        $bFile = $this->upload('bsahip', UploadedFile::fake()->create('gizli.pdf', 50, 'application/pdf'));

        $this->loginAs('sahip')->get($this->a('/dosyalar/'.$bFile->id.'/indir'))->assertNotFound();
        $this->loginAs('sahip')->delete($this->a('/dosyalar/'.$bFile->id))->assertNotFound();

        Storage::disk('local')->assertExists($bFile->path);
    }

    public function test_modul_kurali_ile_indirme_izni(): void
    {
        $file = $this->upload('uye1', UploadedFile::fake()->create('gorev.pdf', 10, 'application/pdf'));
        StoredFile::withoutGlobalScope(OrganizationScope::class)->whereKey($file->id)->update(['owner_type' => 'deneme_gorev', 'owner_id' => 1]);

        FileStorage::authorizeOwnerUsing('deneme_gorev', fn (User $user) => $user->email === 'uye2@test.com');

        $this->loginAs('uye2')->get($this->a('/dosyalar/'.$file->id.'/indir'))->assertOk();
    }

    public function test_dosyayi_yukleyen_siler_baska_uye_silemez(): void
    {
        $file = $this->upload('uye1', UploadedFile::fake()->create('not.txt', 1, 'text/plain'));

        $this->loginAs('uye2')->delete($this->a('/dosyalar/'.$file->id))->assertForbidden();
        $this->loginAs('uye1')->delete($this->a('/dosyalar/'.$file->id))->assertRedirect();

        Storage::disk('local')->assertMissing($file->path);
        $this->assertDatabaseMissing('files', ['id' => $file->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'file.deleted', 'organization_id' => $this->a->id]);
    }
}
