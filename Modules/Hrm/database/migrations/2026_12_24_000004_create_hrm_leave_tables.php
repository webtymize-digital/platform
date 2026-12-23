<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 3 - İzin ve Devamsızlık: izin türleri, resmi tatiller, bakiyeler, talepler, devamsızlık kayıtları. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('is_paid')->default(true);
            $table->string('accrual', 10)->default('unlimited');     // unlimited | fixed | seniority
            $table->decimal('annual_days', 5, 1)->nullable();         // fixed: yıllık hak
            $table->json('seniority_tiers')->nullable();              // seniority: [{years, days}]
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('hrm_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('name', 100);
            $table->timestamps();

            $table->unique(['organization_id', 'date']);
        });

        // Elle ayarlanmış yıllık hak (yoksa türün kuralından hesaplanır). Kullanılan gün talepten hesaplanır, burada tutulmaz.
        Schema::create('hrm_leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('hrm_leave_types')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('entitled', 5, 1);
            $table->timestamps();

            $table->unique(['organization_id', 'employee_id', 'leave_type_id', 'year'], 'hrm_leave_balances_unique');
        });

        Schema::create('hrm_leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('hrm_leave_types')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('day_part', 10)->default('full');          // full | morning | afternoon
            $table->decimal('days', 5, 1);
            $table->string('reason', 500)->nullable();
            $table->string('status', 10)->default('pending');         // pending | approved | rejected | cancelled
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->unsignedBigInteger('decided_by_user_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'employee_id', 'start_date']);
        });

        Schema::create('hrm_absences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->restrictOnDelete();
            $table->date('date');
            $table->string('kind', 12);                               // izinsiz | gec | erken
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('recorded_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'employee_id', 'date']);
        });

        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->boolean('leave_defaults_seeded')->default(false);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['hrm_leave_types', 'hrm_holidays', 'hrm_leave_balances', 'hrm_leave_requests', 'hrm_absences'] as $table) {
                DatabaseContext::enableRowLevelSecurity($table);
            }
        }
    }

    public function down(): void
    {
        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->dropColumn('leave_defaults_seeded');
        });
        Schema::dropIfExists('hrm_absences');
        Schema::dropIfExists('hrm_leave_requests');
        Schema::dropIfExists('hrm_leave_balances');
        Schema::dropIfExists('hrm_holidays');
        Schema::dropIfExists('hrm_leave_types');
    }
};
