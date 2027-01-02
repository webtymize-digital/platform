<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** CRM görevleri, aktiviteler (zaman çizelgesi), e-posta şablonları ve kullanıcı bildirim tercihleri. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('assigned'); // assigned | in_progress | done
            $table->timestamp('due_at')->nullable();
            $table->timestamp('remind_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->string('related_type', 20)->nullable(); // company | contact | lead | opportunity
            $table->unsignedBigInteger('related_id')->nullable();
            $table->foreignId('owner_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('created_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'due_at']);
            $table->index(['organization_id', 'related_type', 'related_id']);
            $table->index(['organization_id', 'remind_at']);
        });

        Schema::create('crm_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // call | email | meeting | note | other
            $table->string('subject', 200);
            $table->text('body')->nullable();
            $table->timestamp('occurred_at');
            $table->string('related_type', 20);
            $table->unsignedBigInteger('related_id');
            $table->string('to_email', 200)->nullable();
            $table->foreignId('created_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'related_type', 'related_id', 'occurred_at'], 'crm_act_related_idx');
            $table->index(['organization_id', 'occurred_at']);
        });

        Schema::create('crm_email_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('subject', 200);
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('crm_user_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->boolean('notify_task_assigned')->default(true);
            $table->boolean('notify_task_reminder')->default(true);
            $table->boolean('notify_mail')->default(false);
            $table->timestamps();

            $table->unique(['organization_id', 'membership_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['crm_tasks', 'crm_activities', 'crm_email_templates', 'crm_user_preferences'] as $t) {
                DatabaseContext::enableRowLevelSecurity($t);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_user_preferences');
        Schema::dropIfExists('crm_email_templates');
        Schema::dropIfExists('crm_activities');
        Schema::dropIfExists('crm_tasks');
    }
};
