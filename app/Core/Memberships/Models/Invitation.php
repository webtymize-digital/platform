<?php

namespace App\Core\Memberships\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Bir e-posta adresinin firmaya davet kaydı. */
class Invitation extends Model
{
    use BelongsToOrganization;

    public const VALID_DAYS = 7;

    protected $fillable = ['organization_id', 'email', 'role', 'product_access', 'invited_by_admin_id', 'invited_by_user_id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'product_access' => 'array',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Yeni bir davet kodu üretir, özetini ve süresini kaydeder ve kodun kendisini döndürür.
     * Kod yalnızca e-postadaki bağlantıda bulunur; eski kod bu işlemle geçersiz olur.
     */
    public function issueToken(): string
    {
        $token = Str::random(64);

        $this->token_hash = self::hashToken($token);
        $this->expires_at = now()->addDays(self::VALID_DAYS);
        $this->save();

        return $token;
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at === null || $this->expires_at->isPast();
    }

    public function isPending(): bool
    {
        return ! $this->isAccepted() && ! $this->isExpired();
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isAccepted() => 'Kabul edildi',
            $this->isExpired() => 'Süresi doldu',
            default => 'Bekliyor',
        };
    }

    public function roleLabel(): string
    {
        return Membership::ROLE_LABELS[$this->role] ?? $this->role;
    }
}
