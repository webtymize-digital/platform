<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 10 - Ücret ve Yan Haklar: ücret geçmişi, yan haklar, pozisyon ücret aralıkları ve departman bütçeleri. Tutarlar şifreli saklanır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->restrictOnDelete();
            $table->date('effective_date');
            $table->text('gross');                                   // şifreli
            $table->text('net')->nullable();                         // şifreli
            $table->string('currency', 3)->default('TRY');
            $table->string('period', 10)->default('aylik');          // aylik | gunluk | saatlik
            $table->string('reason', 255)->nullable();
            $table->string('status', 10)->default('approved');       // pending | approved | rejected
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->unsignedBigInteger('decided_by_user_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'employee_id', 'effective_date']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('hrm_benefit_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('hrm_employee_benefits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->restrictOnDelete();
            $table->foreignId('benefit_type_id')->constrained('hrm_benefit_types')->restrictOnDelete();
            $table->text('amount')->nullable();                      // şifreli; sigorta gibi tutarsız haklarda boş
            $table->string('period', 10)->default('aylik');          // aylik | yillik | tek_sefer
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'employee_id']);
        });

        Schema::create('hrm_salary_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('position_id')->constrained('hrm_positions')->cascadeOnDelete();
            $table->text('min_gross');                               // şifreli
            $table->text('max_gross');                               // şifreli
            $table->timestamps();

            $table->unique(['organization_id', 'position_id']);
        });

        Schema::create('hrm_department_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('hrm_departments')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->text('monthly_gross');                           // şifreli: aylık toplam brüt ücret bütçesi
            $table->timestamps();

            $table->unique(['organization_id', 'department_id', 'year']);
        });

        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->boolean('salary_defaults_seeded')->default(false);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['hrm_salaries', 'hrm_benefit_types', 'hrm_employee_benefits', 'hrm_salary_bands', 'hrm_department_budgets'] as $table) {
                DatabaseContext::enableRowLevelSecurity($table);
            }
        }
    }

    public function down(): void
    {
        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->dropColumn('salary_defaults_seeded');
        });
        Schema::dropIfExists('hrm_department_budgets');
        Schema::dropIfExists('hrm_salary_bands');
        Schema::dropIfExists('hrm_employee_benefits');
        Schema::dropIfExists('hrm_benefit_types');
        Schema::dropIfExists('hrm_salaries');
    }
};
