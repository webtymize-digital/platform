<?php

namespace App\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Sisteme giriş yapan gerçek kişi. Firmaya bağlı değildir:
 * hangi firmalarda olduğu memberships tablosundan gelir.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Profil resminin adresi (yoksa null; harf simgesi gösterilir). */
    public function avatarUrl(): ?string
    {
        return \App\Core\Authentication\Avatars::url($this);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** Kullanıcının verilen firmadaki aktif üyeliği (yoksa null). */
    public function activeMembershipIn(Organization $organization): ?Membership
    {
        return $this->memberships()
            ->where('organization_id', $organization->getKey())
            ->where('status', Membership::STATUS_ACTIVE)
            ->first();
    }
}
