<?php

namespace Modules\Projects\Support;

use App\Core\Memberships\Models\Membership;
use App\Core\Permissions\Models\ProductAccess;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectMember;

/**
 * Projects yetki kuralları (sunucu tarafında uygulanır).
 *
 * Firma düzeyi: Sahip/Yönetici ya da ürün rolü "Yönetici" olan kullanıcı sistem yöneticisidir (tüm projeleri görür ve yönetir).
 * Diğer kullanıcılar yalnızca üye oldukları projeleri görür; hesap sahibi olmak tüm projelere erişim anlamına gelmez.
 * Proje düzeyi: proje yöneticisi ve ekip üyesi (görev ekler ve düzenler), görüntüleyici (yalnızca okur).
 * Ürün rolü "Görüntüleyici" olan kullanıcı, üyesi olduğu projelerde de yalnızca okuyabilir.
 */
class ProjectsAccess
{
    private ?array $roles = null;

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

        return $m ? ProductAccess::where('membership_id', $m->id)->where('product_key', 'projects')->value('role') : null;
    }

    /** Sistem yöneticisi: firma sahibi/yöneticisi ya da Projects'te "Yönetici" yetkisi olan kullanıcı. */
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

    public function canCreateProject(): bool
    {
        return $this->isAdmin() || $this->productRole() === 'staff';
    }

    /** Kullanıcının projedeki etkin rolü: manager | member | viewer | null (erişimi yok). */
    public function roleIn(Project $project): ?string
    {
        $mid = $this->membershipId();
        if ($mid === null) {
            return null;
        }
        $this->roles ??= ProjectMember::where('membership_id', $mid)->pluck('role', 'project_id')->all();

        if ($this->isAdmin()) {
            return 'manager';
        }
        $role = $this->roles[$project->id] ?? null;
        if ($role === null && (int) $project->manager_membership_id === $mid) {
            $role = 'manager';
        }
        if ($role !== null && $this->productRole() === 'viewer') {
            return 'viewer';
        }

        return $role;
    }

    public function canView(Project $project): bool
    {
        return $this->roleIn($project) !== null;
    }

    /** Görev ekleme, düzenleme, taşıma, yorum yazma. */
    public function canWork(Project $project): bool
    {
        return in_array($this->roleIn($project), ['manager', 'member'], true);
    }

    /**
     * Proje ve pano ayarları, sütun menüsü, üye yönetimi, otomasyon, arşivleme, silme:
     * yalnızca panelin Yönetici hesapları. Proje içindeki "proje yöneticisi" rolü bu yetkiyi vermez.
     */
    public function canManage(Project $project): bool
    {
        return $this->isAdmin() && $this->roleIn($project) !== null;
    }

    /** Kullanıcının görebildiği projeler (arşivlenenler dahil değil). */
    public function visibleProjects(bool $archived = false): Builder
    {
        $q = Project::query();
        $archived ? $q->whereNotNull('archived_at') : $q->whereNull('archived_at');

        if (! $this->isAdmin()) {
            $mid = $this->membershipId() ?? 0;
            $q->where(function (Builder $w) use ($mid) {
                $w->where('manager_membership_id', $mid)
                    ->orWhereIn('id', ProjectMember::where('membership_id', $mid)->select('project_id'));
            });
        }

        return $q;
    }

    /** Proje üyesi ya da yöneticisi olarak atanabilecek firma kullanıcıları (Projects erişimi olanlar). */
    public function assignableMemberships(): \Illuminate\Support\Collection
    {
        return Membership::query()
            ->where('status', Membership::STATUS_ACTIVE)
            ->whereIn('id', ProductAccess::where('product_key', 'projects')->select('membership_id'))
            ->with('user')
            ->get()
            ->sortBy(fn (Membership $m) => mb_strtolower($m->user->name ?? ''))
            ->values();
    }
}
