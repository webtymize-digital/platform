<?php

namespace App\Core\Subscriptions;

use App\Core\Files\Models\StoredFile;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Models\Product;
use App\Core\Subscriptions\Models\SubscriptionItem;
use App\Core\Tenancy\OrganizationScope;
use Illuminate\Support\Collection;

/**
 * Firmanın hangi ürünleri kullanabildiği ve kullanıcı kapasitesi.
 *
 * Kapasite kuralı: sayılan kullanıcı = en az bir aktif ürüne erişimi olan, üyeliği aktif benzersiz kişi.
 * Hiçbir ürüne erişimi olmayan üye kapasiteden düşmez.
 *
 * Sorgular firmayı her zaman açıkça belirtir; firma isteğinde RLS de aynı sınırı uygular,
 * panelde (firma bağlamı yokken) de doğru çalışır.
 */
class Entitlements
{
    /** Şu an kullanılabilir ürün anahtarları (aktif kalem, tarih aralığında, katalogda açık). */
    public function activeProductKeys(Organization $organization): array
    {
        return SubscriptionItem::withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organization->id)
            ->where('status', SubscriptionItem::STATUS_ACTIVE)
            ->whereDate('starts_at', '<=', today())
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', today()))
            ->whereIn('product_key', Product::where('is_active', true)->pluck('key'))
            ->pluck('product_key')
            ->unique()
            ->values()
            ->all();
    }

    /** Aktif ürünler, katalog sırasıyla. */
    public function activeProducts(Organization $organization): Collection
    {
        return Product::whereIn('key', $this->activeProductKeys($organization))->orderBy('id')->get();
    }

    public function hasProduct(Organization $organization, string $productKey): bool
    {
        return in_array($productKey, $this->activeProductKeys($organization), true);
    }

    /** Kapasiteden düşen kullanıcı sayısı. */
    public function usedSeats(Organization $organization): int
    {
        return ProductAccess::withoutGlobalScope(OrganizationScope::class)
            ->join('memberships', 'memberships.id', '=', 'product_access.membership_id')
            ->where('product_access.organization_id', $organization->id)
            ->where('memberships.status', Membership::STATUS_ACTIVE)
            ->whereIn('product_access.product_key', $this->activeProductKeys($organization))
            ->distinct()
            ->count('product_access.membership_id');
    }

    /** Firmanın kullandığı depolama (bayt): yüklenen tüm dosyaların toplamı. */
    public function usedStorageBytes(Organization $organization): int
    {
        return (int) StoredFile::withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organization->id)
            ->sum('size');
    }

    public function storageLimitBytes(Organization $organization): int
    {
        return $organization->storage_mb * 1024 * 1024;
    }

    /**
     * Şirketin kendi firmasında (platform.own_organization) kullanıcı sınırı yoktur;
     * müşteri firmalarında paketteki kullanıcı kapasitesi geçerlidir.
     */
    public function hasSeatLimit(Organization $organization): bool
    {
        return $organization->subdomain !== config('platform.own_organization');
    }

    /** Bu üye şu an kapasiteden bir yer tutuyor mu? */
    public function occupiesSeat(Membership $membership): bool
    {
        if (! $membership->isActive()) {
            return false;
        }

        $organization = Organization::findOrFail($membership->organization_id);

        return ProductAccess::withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $membership->organization_id)
            ->where('membership_id', $membership->id)
            ->whereIn('product_key', $this->activeProductKeys($organization))
            ->exists();
    }

    /** Üyeye ürün erişimi açılırsa / üye yeniden açılırsa kapasite yeter mi? */
    public function canTakeSeat(Organization $organization, Membership $membership): bool
    {
        if (! $this->hasSeatLimit($organization)) {
            return true;
        }

        return $this->occupiesSeat($membership) || $this->usedSeats($organization) < $organization->user_capacity;
    }

    /** Üyenin ürün erişimleri: [product_key => role], yalnızca aktif ürünler. */
    public function accessOf(Membership $membership): array
    {
        $organization = Organization::findOrFail($membership->organization_id);

        return ProductAccess::withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $membership->organization_id)
            ->where('membership_id', $membership->id)
            ->whereIn('product_key', $this->activeProductKeys($organization))
            ->pluck('role', 'product_key')
            ->all();
    }
}
