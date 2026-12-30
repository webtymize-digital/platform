<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Kullanıcıya özel bildirim tercihleri ve ana sayfa kartları; görevlere teslim hatırlatması işaretleri. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects_user_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->boolean('notify_assigned')->default(true);
            $table->boolean('notify_commented')->default(true);
            $table->boolean('notify_due')->default(true);
            $table->boolean('notify_added')->default(true);
            $table->boolean('notify_mail')->default(false);
            $table->unsignedTinyInteger('due_days')->default(2);      // teslimine kaç gün kala hatırlat
            $table->json('hidden_cards')->nullable();                 // ana sayfada gizlenen kartlar
            $table->timestamps();

            $table->unique(['organization_id', 'membership_id']);
        });

        Schema::table('projects_tasks', function (Blueprint $table) {
            $table->timestamp('due_reminded_at')->nullable();
            $table->timestamp('overdue_reminded_at')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DatabaseContext::enableRowLevelSecurity('projects_user_preferences');
        }
    }

    public function down(): void
    {
        Schema::table('projects_tasks', function (Blueprint $table) {
            $table->dropColumn(['due_reminded_at', 'overdue_reminded_at']);
        });
        Schema::dropIfExists('projects_user_preferences');
    }
};
