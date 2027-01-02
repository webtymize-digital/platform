<?php

namespace App\Core\Notifications\Models;

use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;

/** Bildirim okuma modeli: yalnızca aktif firmanın bildirimleri (global scope + RLS). */
class WorkspaceNotification extends DatabaseNotification
{
    use BelongsToOrganization;

    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->getKey());
    }

    /**
     * Ürün adresinde (hrm., projects.) yalnızca o ürünün bildirimleri görünür; ürün erişimi/rol gibi
     * çalışma alanı bildirimleri ürün panellerine karışmaz. Ürün adresi dışında hepsi görünür.
     */
    public function scopeForProductHost(Builder $query, ?string $host): Builder
    {
        $namespaces = ['hrm' => 'Modules\\Hrm\\Notifications\\', 'projects' => 'Modules\\Projects\\Notifications\\', 'crm' => 'Modules\\Crm\\Notifications\\'];

        if ($host === null || ! isset($namespaces[$host])) {
            return $query;
        }

        // LIKE'ta ters bölü kaçış karakteridir; ad alanı ayracı için ikiye katlanır
        return $query->where('type', 'like', str_replace('\\', '\\\\', $namespaces[$host]).'%');
    }

    /** Yalnızca firma içi yollara yönlendir (dış adrese yönlendirme yok). */
    public function safePath(): string
    {
        $url = (string) ($this->data['url'] ?? '/');

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\') ? $url : '/';
    }
}
