<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * İşlem kayıtları. Firma işlemlerinde organization_id dolu, panel işlemlerinde boştur
 * (panel kayıtları firmalara görünmez). Kayıtlar değiştirilemez ve silinemez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('actor_type', 10);                 // user | admin | system
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();         // o anki ad (sonradan değişse de kayıt aynı kalır)
            $table->string('action', 60);
            $table->string('description', 500);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DatabaseContext::enableRowLevelSecurity('audit_logs');

            // Firma istekleri kayıt ekleyebilir ama değiştiremez ve silemez
            $role = config('platform.tenant_db_role');
            DB::unprepared("REVOKE UPDATE, DELETE, TRUNCATE ON audit_logs FROM \"{$role}\"");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
