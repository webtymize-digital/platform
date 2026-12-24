<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 6 - İşe Başlama ve İşten Ayrılma: şablonlar, süreçler, görevler ve zimmetler. */
return new class extends Migration
{
    private array $tables = ['hrm_process_templates', 'hrm_process_template_items', 'hrm_processes', 'hrm_process_tasks', 'hrm_process_assets'];

    public function up(): void
    {
        Schema::create('hrm_process_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);                                   // onboarding | offboarding
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'kind', 'name']);
        });

        Schema::create('hrm_process_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->constrained('hrm_process_templates')->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('responsible', 60)->nullable();                // "İnsan Kaynakları", "Bilgi İşlem"…
            $table->smallInteger('due_days')->default(0);                 // süreç tarihinden kaç gün sonra
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('hrm_processes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->restrictOnDelete();
            $table->string('kind', 12);
            $table->string('status', 10)->default('open');                // open | done | cancelled
            $table->date('process_date');                                 // işe başlama / ayrılış tarihi
            $table->string('reason', 255)->nullable();                    // ayrılma nedeni
            $table->foreignId('handover_employee_id')->nullable()->constrained('hrm_employees')->nullOnDelete();   // iş devri
            $table->text('notes')->nullable();                            // çıkış görüşmesi ve değerlendirme notları
            $table->unsignedBigInteger('template_id')->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'employee_id']);
        });

        Schema::create('hrm_process_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('process_id')->constrained('hrm_processes')->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('responsible', 60)->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('hrm_employees')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->boolean('is_done')->default(false);
            $table->timestamp('done_at')->nullable();
            $table->unsignedBigInteger('done_by_user_id')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['process_id', 'sort']);
        });

        Schema::create('hrm_process_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('process_id')->constrained('hrm_processes')->cascadeOnDelete();
            $table->string('name', 160);
            $table->date('returned_at')->nullable();
            $table->timestamps();
        });

        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->boolean('process_defaults_seeded')->default(false);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ($this->tables as $table) {
                DatabaseContext::enableRowLevelSecurity($table);
            }
        }
    }

    public function down(): void
    {
        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->dropColumn('process_defaults_seeded');
        });

        foreach (array_reverse($this->tables) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
