<?php

namespace App\Core\Memberships\Models;

use App\Core\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bir kullanıcının bir firmadaki üyeliği ve firma rolü. */
class Membership extends Model
{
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

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
