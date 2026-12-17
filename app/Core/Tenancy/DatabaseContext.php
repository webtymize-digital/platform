<?php

namespace App\Core\Tenancy;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Firma isteği süresince veritabanı oturumunu kısıtlı role geçirir ve
 * aktif firmayı PostgreSQL'e bildirir. RLS kuralları bu bilgiyle çalışır.
 * PostgreSQL dışındaki sürücülerde (ör. sqlite) hiçbir şey yapmaz.
 */
class DatabaseContext
{
    public const SETTING = 'app.organization_id';

    public function enter(int $organizationId): void
    {
        if (! $this->supported()) {
            return;
        }

        DB::statement('SET ROLE '.$this->role());
        DB::select('SELECT set_config(?, ?, false)', [self::SETTING, (string) $organizationId]);
    }

    public function leave(): void
    {
        if (! $this->supported()) {
            return;
        }

        try {
            DB::statement('RESET ROLE');
            DB::select('SELECT set_config(?, ?, false)', [self::SETTING, '']);
        } catch (Throwable) {
            // İstek sırasında işlem (transaction) bozulduysa sıfırlama başarısız olabilir;
            // bağlantı zaten istek sonunda kapanır.
        }
    }

    public static function enableRowLevelSecurity(string $table): void
    {
        $condition = "organization_id = NULLIF(current_setting('".self::SETTING."', true), '')::bigint";

        DB::unprepared("ALTER TABLE \"{$table}\" ENABLE ROW LEVEL SECURITY");
        DB::unprepared("DROP POLICY IF EXISTS organization_isolation ON \"{$table}\"");
        DB::unprepared("CREATE POLICY organization_isolation ON \"{$table}\" USING ({$condition}) WITH CHECK ({$condition})");
    }

    public static function disableRowLevelSecurity(string $table): void
    {
        DB::unprepared("DROP POLICY IF EXISTS organization_isolation ON \"{$table}\"");
        DB::unprepared("ALTER TABLE \"{$table}\" DISABLE ROW LEVEL SECURITY");
    }

    private function supported(): bool
    {
        return DB::getDriverName() === 'pgsql';
    }

    private function role(): string
    {
        return '"'.str_replace('"', '', config('platform.tenant_db_role')).'"';
    }
}
