<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Webtymize Projects - Aşama 1: projeler, üyeler, panolar, sütunlar, yatay alanlar, görevler, alt görevler, yorumlar, işlem geçmişi. */
return new class extends Migration
{
    private array $tables = [
        'projects_projects', 'projects_members', 'projects_boards', 'projects_columns', 'projects_swimlanes',
        'projects_tasks', 'projects_task_participants', 'projects_subtasks', 'projects_comments', 'projects_activities',
    ];

    public function up(): void
    {
        Schema::create('projects_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->foreignId('manager_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('status', 20)->default('planning');       // planning | active | done | cancelled
            $table->string('priority', 10)->default('normal');       // low | normal | high | urgent
            $table->string('color', 7)->default('#2F2A6B');
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'archived_at']);
        });

        Schema::create('projects_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects_projects')->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->string('role', 12)->default('member');            // manager | member | viewer
            $table->timestamps();

            $table->unique(['project_id', 'membership_id']);
        });

        Schema::create('projects_boards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects_projects')->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_default')->default(false);
            $table->boolean('use_swimlanes')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'position']);
        });

        Schema::create('projects_columns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('board_id')->constrained('projects_boards')->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedInteger('position')->default(0);
            $table->unsignedSmallInteger('wip_limit')->nullable();
            $table->boolean('is_done')->default(false);               // bu sütuna taşınan görev tamamlanmış sayılır
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['board_id', 'position']);
        });

        Schema::create('projects_swimlanes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('board_id')->constrained('projects_boards')->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('projects_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects_projects')->cascadeOnDelete();
            $table->foreignId('board_id')->constrained('projects_boards')->cascadeOnDelete();
            $table->foreignId('column_id')->constrained('projects_columns')->restrictOnDelete();
            $table->foreignId('swimlane_id')->nullable()->constrained('projects_swimlanes')->nullOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->foreignId('assignee_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('priority', 10)->default('normal');       // low | normal | high | urgent
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->unsignedInteger('estimate_minutes')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->index(['board_id', 'column_id', 'position']);
            $table->index(['organization_id', 'assignee_membership_id']);
            $table->index(['organization_id', 'due_date']);
        });

        Schema::create('projects_task_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained('projects_tasks')->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['task_id', 'membership_id']);
        });

        Schema::create('projects_subtasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained('projects_tasks')->cascadeOnDelete();
            $table->string('title', 200);
            $table->foreignId('assignee_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('projects_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained('projects_tasks')->cascadeOnDelete();
            $table->foreignId('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->text('body');
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            $table->index(['task_id', 'created_at']);
        });

        Schema::create('projects_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects_projects')->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('projects_tasks')->cascadeOnDelete();
            $table->foreignId('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('actor_name', 120)->nullable();
            $table->string('event', 40);
            $table->string('summary', 300);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['project_id', 'created_at']);
            $table->index(['task_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ($this->tables as $t) {
                DatabaseContext::enableRowLevelSecurity($t);
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->tables) as $t) {
            Schema::dropIfExists($t);
        }
    }
};
