<?php

namespace App\Core\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Veri izolasyonunun 1. katmanı: firmaya ait modellerin her sorgusuna
 * "where organization_id = aktif firma" ekler.
 */
class OrganizationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $current = app(CurrentOrganization::class);

        if ($current->check()) {
            $builder->where($model->qualifyColumn('organization_id'), $current->id());

            return;
        }

        // Web isteğinde aktif firma yoksa hiçbir satır dönmesin (güvenli taraf).
        // Komut satırı (migration, seeder, testlerin hazırlık kısmı) firma dışı çalışır.
        if (! app()->runningInConsole()) {
            $builder->whereRaw('1 = 0');
        }
    }
}
