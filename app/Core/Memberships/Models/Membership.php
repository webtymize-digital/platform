<?php

namespace App\Core\Memberships\Models;

use App\Core\Permissions\Models\ProductAccess;
use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bir kullanıcının bir firmadaki üyeliği ve firma rolü. */
class Membership extends Model
{
    use BelongsToOrganization;

    public const ROLE_OWNER = 'owner';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_MEMBER = 'member';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_DISABLED = 'disabled';

    public const ROLE_LABELS = [
        self::ROLE_OWNER => 'Sahip',
        self::ROLE_ADMIN => 'Yönetici',
        self::ROLE_MEMBER => 'Üye',
    ];

    protected $fillable = ['organization_id', 'user_id', 'role', 'status'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function productAccess(): HasMany
    {
        return $this->hasMany(ProductAccess::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? $this->role;
    }
}
