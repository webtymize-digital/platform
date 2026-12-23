<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** İK temeli: firma ayarları (modül/özellik anahtarları), roller ve rol atamaları. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('modules');                                  // {"personel": true, "izin": false, ...}
            $table->json('features')->nullable();                     // {"izin.saatlik": false}; yoksa açık sayılır
            $table->string('personnel_number_mode', 10)->default('auto');   // auto | manual
            $table->timestamps();
        });

        Schema::create('hrm_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('system_key', 40)->nullable();             // hazır rollerde dolu (silinemez)
            $table->string('name', 80);
            $table->string('scope', 12)->default('all');              // all | department | self
            $table->json('permissions');
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
            $table->unique(['organization_id', 'system_key']);
        });

        Schema::create('hrm_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->foreignId('hrm_role_id')->constrained('hrm_roles')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['membership_id', 'hrm_role_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['hrm_settings', 'hrm_roles', 'hrm_role_assignments'] as $table) {
                DatabaseContext::enableRowLevelSecurity($table);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hrm_role_assignments');
        Schema::dropIfExists('hrm_roles');
        Schema::dropIfExists('hrm_settings');
    }
};
