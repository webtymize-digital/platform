<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Kullanıcının kendi kayıtlı görev filtreleri. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects_saved_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->string('name', 80);
            $table->json('params');
            $table->timestamps();

            $table->index(['organization_id', 'membership_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DatabaseContext::enableRowLevelSecurity('projects_saved_filters');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('projects_saved_filters');
    }
};
