<?php

namespace Tests\Feature\Core;

use App\Core\Files\FileStorage;
use App\Core\Organizations\Models\Organization;
use App\Core\Subscriptions\Entitlements;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StorageQuotaTest extends TestCase
{
    use RefreshDatabase;

    public function test_depolama_dolunca_yukleme_reddedilir_ve_firmalar_ayri_sayilir(): void
    {
        Storage::fake('local');
        $a = Organization::create(['name' => 'A', 'subdomain' => 'firmaa', 'user_capacity' => 5, 'storage_mb' => 1]);
        $b = Organization::create(['name' => 'B', 'subdomain' => 'firmab', 'user_capacity' => 5, 'storage_mb' => 1]);
        $current = app(CurrentOrganization::class);
        $files = app(FileStorage::class);

        $current->set($a);
        $files->store(UploadedFile::fake()->create('bir.pdf', 600, 'application/pdf'));

        try {
            $files->store(UploadedFile::fake()->create('iki.pdf', 600, 'application/pdf'));
            $this->fail('Depolama limiti aşılabildi.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Depolama alanınız dolu', $e->getMessage());
        }

        // B'nin alanı A'dan bağımsız
        $current->set($b);
        $files->store(UploadedFile::fake()->create('uc.pdf', 600, 'application/pdf'));
        $current->clear();

        $this->assertSame(600 * 1024, app(Entitlements::class)->usedStorageBytes($a));
        $this->assertSame(600 * 1024, app(Entitlements::class)->usedStorageBytes($b));
    }
}
