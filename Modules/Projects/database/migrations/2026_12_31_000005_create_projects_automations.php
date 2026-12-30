<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Proje otomasyon kuralları: "şu olunca şunu yap". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects_automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects_projects')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('trigger', 20);              // moved | done | priority | assigned
            $table->string('trigger_value', 40)->nullable();
            $table->string('action', 20);               // notify_manager | notify_assignee | notify_member | set_priority | assign | add_label
            $table->string('action_value', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'trigger']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DatabaseContext::enableRowLevelSecurity('projects_automations');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('projects_automations');
    }
};
