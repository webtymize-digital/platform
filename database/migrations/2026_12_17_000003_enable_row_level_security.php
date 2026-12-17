<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Veri izolasyonunun 3. katmanı: PostgreSQL Row Level Security.
 *
 * - "platform_app" adında giriş yapamayan (NOLOGIN), kısıtlı bir rol oluşturur.
 *   Firma istekleri bu role geçerek çalışır (bkz. DatabaseContext).
 * - Firmaya ait tablolarda RLS açılır: satır yalnızca organization_id, oturumdaki
 *   app.organization_id ile aynıysa görünür/yazılabilir. Değer yoksa hiçbir satır görünmez.
 *
 * Yeni firmaya ait tablo eklendiğinde: o tablonun migration'ında
 * DatabaseContext::enableRowLevelSecurity('tablo_adi') çağrılır.
 */
return new class extends Migration
{
    private const TENANT_TABLES = ['memberships'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $role = config('platform.tenant_db_role');

        DB::unprepared(<<<SQL
            DO \$\$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$role}') THEN
                    CREATE ROLE "{$role}" NOLOGIN NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;
                END IF;
            END
            \$\$;
        SQL);

        // Uygulamanın bağlandığı kullanıcı bu role geçebilsin (SET ROLE)
        DB::unprepared("GRANT \"{$role}\" TO CURRENT_USER");

        // Veri okuma/yazma izni; tablo oluşturma, silme, şema değiştirme yetkisi yok
        DB::unprepared("GRANT USAGE ON SCHEMA public TO \"{$role}\"");
        DB::unprepared("GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO \"{$role}\"");
        DB::unprepared("GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO \"{$role}\"");
        DB::unprepared("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO \"{$role}\"");
        DB::unprepared("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO \"{$role}\"");

        foreach (self::TENANT_TABLES as $table) {
            \App\Core\Tenancy\DatabaseContext::enableRowLevelSecurity($table);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TENANT_TABLES as $table) {
            \App\Core\Tenancy\DatabaseContext::disableRowLevelSecurity($table);
        }
        // Rol bilerek silinmez: aynı sunucudaki diğer veritabanları (ör. test) da kullanır.
    }
};
