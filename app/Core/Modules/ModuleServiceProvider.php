<?php

namespace App\Core\Modules;

use App\Core\Permissions\EnsureProductAccess;
use App\Core\Tenancy\EnsureOrganizationMember;
use App\Core\Tenancy\ResolveOrganization;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Ürün modüllerinin ortak taban sınıfı (Modules/Projects, Modules/Crm, Modules/Hrm…).
 *
 * Her modül yalnızca kendi ürün anahtarını, adres önekini ve rota dosyasını verir.
 * Rotalar otomatik olarak şu korumaların arkasında açılır:
 *   firma çözümleme (+RLS) → giriş → firma üyeliği → ürün aboneliği ve kullanıcının ürün erişimi
 * Böylece bir modül bu kontrolleri unutamaz.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** Ürün anahtarı: products tablosundaki key (projects | crm | hrm) */
    abstract protected function productKey(): string;

    /** Müşteri alanındaki Türkçe adres öneki, ör. "projeler" → abc.webtymize.com/projeler */
    abstract protected function pathPrefix(): string;

    /** Modül klasörü (rotalar, görünümler, migration'lar buradan yüklenir) */
    abstract protected function modulePath(): string;

    public function boot(): void
    {
        $path = $this->modulePath();

        if (is_dir($path.'/resources/views')) {
            $this->loadViewsFrom($path.'/resources/views', $this->productKey());
        }

        if (is_dir($path.'/database/migrations')) {
            $this->loadMigrationsFrom($path.'/database/migrations');
        }

        if (is_file($path.'/routes.php')) {
            Route::domain('{organization}.'.config('platform.domain'))
                ->middleware([
                    'web',
                    ResolveOrganization::class,
                    'auth:web',
                    EnsureOrganizationMember::class,
                    EnsureProductAccess::class.':'.$this->productKey(),
                ])
                ->prefix($this->pathPrefix())
                ->as($this->productKey().'.')
                ->group($path.'/routes.php');
        }
    }
}
