<?php

namespace Modules\Crm\Support;

use App\Core\Memberships\Models\Membership;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;

/**
 * CRM yetki kuralları (sunucu tarafında uygulanır).
 *
 * Yönetici (firma sahibi/yöneticisi ya da CRM'de "Yönetici" rolü olan kullanıcı): tüm kayıtları görür ve yönetir, ayarlara girer.
 * Kullanıcı: kayıt oluşturur; yalnızca sorumlusu kendisi olan ya da kendisinin oluşturduğu kayıtları görür ve düzenler.
 * Görüntüleyici: aynı görünürlük kapsamında yalnızca okur.
 */
class CrmAccess
{
    public function __construct(private CurrentOrganization $current) {}

    public function membership(): ?Membership
    {
        return $this->current->membership();
    }

    public function membershipId(): ?int
    {
        return $this->membership()?->id;
    }

    public function productRole(): ?string
    {
        $role = request()->attributes->get('product_role');
        if ($role !== null) {
            return $role;
        }
        $m = $this->membership();

        return $m ? ProductAccess::where('membership_id', $m->id)->where('product_key', 'crm')->value('role') : null;
    }

    public function isAdmin(): bool
    {
        $m = $this->membership();

        if ($m === null) {
            return false;
        }
        // Hesap sahibi bu panelde "Kullanıcı" seçtiyse yönetici yetkileri uygulanmaz
        if ($m->role === Membership::ROLE_OWNER && in_array($this->productRole(), ['staff', 'viewer'], true)) {
            return false;
        }

        return in_array($m->role, [Membership::ROLE_OWNER, Membership::ROLE_ADMIN], true) || $this->productRole() === 'manager';
    }

    public function canWrite(): bool
    {
        return $this->isAdmin() || $this->productRole() === 'staff';
    }

    /** Kaydı görebilir mi: yönetici hepsini, diğerleri yalnızca sorumlusu ya da oluşturanı kendisi olan kayıtları. */
    public function canSee(object $record): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        $id = $this->membershipId();

        return $id !== null && ((int) $record->owner_membership_id === $id || (int) $record->created_by_membership_id === $id);
    }

    public function canEdit(object $record): bool
    {
        return $this->canWrite() && $this->canSee($record);
    }

    /** Listeleri görünürlük kapsamına göre daraltır. */
    public function scope(Builder $query): Builder
    {
        if ($this->isAdmin()) {
            return $query;
        }
        $id = $this->membershipId() ?? 0;

        return $query->where(fn (Builder $q) => $q->where('owner_membership_id', $id)->orWhere('created_by_membership_id', $id));
    }

    /** Sorumlu olarak atanabilecek firma kullanıcıları (CRM erişimi olanlar + firma sahibi/yöneticileri). */
    public function assignableMemberships(): \Illuminate\Support\Collection
    {
        return Membership::query()
            ->where('status', Membership::STATUS_ACTIVE)
            ->where(fn ($q) => $q->whereIn('id', ProductAccess::where('product_key', 'crm')->select('membership_id'))
                ->orWhereIn('role', [Membership::ROLE_OWNER, Membership::ROLE_ADMIN]))
            ->with('user')
            ->get()
            ->sortBy(fn (Membership $m) => mb_strtolower($m->user->name ?? ''))
            ->values();
    }
}
