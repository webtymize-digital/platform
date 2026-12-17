<?php

namespace App\Core\Tenancy;

use App\Core\Organizations\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Firmaya ait her model bu trait'i kullanır:
 * - sorgular otomatik olarak aktif firmayla sınırlanır (OrganizationScope),
 * - yeni kayıtta organization_id otomatik doldurulur,
 * - aktif firma dışındaki bir firmaya kayıt yazılması engellenir.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);

        static::creating(function (Model $model) {
            $current = app(CurrentOrganization::class);

            if ($model->organization_id === null) {
                $model->organization_id = $current->getOrFail()->getKey();

                return;
            }

            if ($current->check() && (int) $model->organization_id !== $current->id()) {
                throw new RuntimeException('Aktif firma dışındaki bir firmaya kayıt yazılamaz.');
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
