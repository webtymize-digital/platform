<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Salt-okunur API anahtarı. Anahtarın kendisi saklanmaz, yalnızca sha256 özeti vardır. */
class HrmApiKey extends Model
{
    use BelongsToOrganization;

    public const SCOPES = [
        'personel' => 'Personel listesi',
        'departman' => 'Departmanlar',
        'pozisyon' => 'Pozisyonlar',
        'izin' => 'İzin kayıtları',
        'devam' => 'Devam (aylık puantaj özeti)',
        'rapor' => 'Raporlama (toplu sayılar)',
    ];

    protected $table = 'hrm_api_keys';

    protected $guarded = ['id', 'organization_id'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'include_contact' => 'boolean', 'expires_at' => 'datetime', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, (array) $this->scopes, true);
    }

    public function statusLabel(): string
    {
        return $this->revoked_at ? 'İptal edildi' : ($this->expires_at && $this->expires_at->isPast() ? 'Süresi doldu' : 'Etkin');
    }
}
