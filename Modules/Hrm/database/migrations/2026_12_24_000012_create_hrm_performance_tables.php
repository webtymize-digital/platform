<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 8 - Performans Yönetimi: hedefler, değerlendirme dönemleri, formlar, değerlendirmeler, geri bildirim. */
return new class extends Migration
{
    private array $tables = ['hrm_review_forms', 'hrm_review_form_items', 'hrm_review_cycles', 'hrm_goals', 'hrm_goal_updates', 'hrm_reviews', 'hrm_review_answers', 'hrm_feedbacks'];

    public function up(): void
    {
        Schema::create('hrm_review_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('hrm_review_form_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_id')->constrained('hrm_review_forms')->cascadeOnDelete();
            $table->string('title', 160);                                 // yetkinlik / soru
            $table->string('description', 300)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('hrm_review_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->date('start_date');
            $table->date('end_date');
            $table->foreignId('form_id')->nullable()->constrained('hrm_review_forms')->nullOnDelete();
            $table->string('status', 10)->default('draft');               // draft | open | closed
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        Schema::create('hrm_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('scope_type', 12);                             // employee | department
            $table->foreignId('employee_id')->nullable()->constrained('hrm_employees')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('hrm_departments')->cascadeOnDelete();
            $table->foreignId('cycle_id')->nullable()->constrained('hrm_review_cycles')->nullOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('unit', 20)->nullable();
            $table->decimal('target_value', 12, 2)->default(100);
            $table->decimal('current_value', 12, 2)->default(0);
            $table->date('due_date')->nullable();
            $table->string('status', 10)->default('pending');             // pending | active | rejected | completed | cancelled
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->unsignedBigInteger('decided_by_user_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'employee_id']);
        });

        Schema::create('hrm_goal_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goal_id')->constrained('hrm_goals')->cascadeOnDelete();
            $table->decimal('value', 12, 2);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('hrm_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cycle_id')->constrained('hrm_review_cycles')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->cascadeOnDelete();           // değerlendirilen
            $table->foreignId('reviewer_id')->constrained('hrm_employees')->cascadeOnDelete();           // değerlendiren
            $table->string('type', 12);                                   // self | manager | peer | subordinate
            $table->string('status', 10)->default('pending');             // pending | submitted
            $table->text('comment')->nullable();
            $table->decimal('score', 3, 2)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['cycle_id', 'employee_id', 'reviewer_id', 'type']);
            $table->index(['organization_id', 'reviewer_id', 'status']);
        });

        Schema::create('hrm_review_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('review_id')->constrained('hrm_reviews')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('hrm_review_form_items')->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->string('comment', 500)->nullable();
        });

        Schema::create('hrm_feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->cascadeOnDelete();           // geri bildirimin konusu / alıcısı
            $table->string('kind', 12);                                   // feedback | suggestion | meeting
            $table->text('body');
            $table->date('meeting_date')->nullable();
            $table->boolean('visible_to_employee')->default(true);
            $table->unsignedBigInteger('author_user_id')->nullable();
            $table->foreignId('author_employee_id')->nullable()->constrained('hrm_employees')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'employee_id']);
        });

        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->string('review_results_visibility', 10)->default('manager');   // hr | manager | employee
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ($this->tables as $t) {
                DatabaseContext::enableRowLevelSecurity($t);
            }
        }
    }

    public function down(): void
    {
        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->dropColumn('review_results_visibility');
        });

        foreach (array_reverse($this->tables) as $t) {
            Schema::dropIfExists($t);
        }
    }
};
