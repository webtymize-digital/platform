<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 4 - Çalışma Süresi ve Devam Takibi: çalışma düzenleri, atamalar, giriş/çıkış kayıtları, değişiklik geçmişi, fazla mesai. */
return new class extends Migration
{
    private array $tables = ['hrm_work_schedules', 'hrm_schedule_assignments', 'hrm_time_entries', 'hrm_time_entry_logs', 'hrm_overtime_requests'];

    public function up(): void
    {
        Schema::create('hrm_work_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->json('work_days');                                    // ISO gün numaraları: 1=Pzt … 7=Paz
            $table->string('start_time', 5);
            $table->string('end_time', 5);                                // başlangıçtan küçük ya da eşitse gece vardiyası (ertesi gün biter)
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->boolean('break_paid')->default(false);
            $table->unsignedSmallInteger('grace_minutes')->default(10);   // geç kalma / erken çıkma toleransı
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('hrm_schedule_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('target_type', 12);                            // department | employee
            $table->unsignedBigInteger('target_id');
            $table->foreignId('schedule_id')->constrained('hrm_work_schedules')->restrictOnDelete();
            $table->date('valid_from');
            $table->timestamps();

            $table->index(['organization_id', 'target_type', 'target_id', 'valid_from'], 'hrm_schedule_assignments_target');
        });

        Schema::create('hrm_time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->restrictOnDelete();
            $table->date('work_date');
            $table->dateTime('clock_in');
            $table->dateTime('clock_out')->nullable();
            $table->string('source', 8)->default('web');                  // web | manual
            $table->string('status', 10)->default('approved');            // pending | approved | rejected
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->unsignedBigInteger('decided_by_user_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'employee_id', 'work_date']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('hrm_time_entry_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained('hrm_time_entries')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 12);                                 // created | edited | approved | rejected
            $table->string('detail', 500)->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('hrm_overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->restrictOnDelete();
            $table->date('work_date');
            $table->unsignedSmallInteger('minutes');
            $table->string('reason', 255)->nullable();
            $table->string('status', 10)->default('pending');             // pending | approved | rejected
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->unsignedBigInteger('decided_by_user_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'employee_id', 'work_date']);
        });

        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->boolean('attendance_defaults_seeded')->default(false);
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
            $table->dropColumn('attendance_defaults_seeded');
        });

        foreach (array_reverse($this->tables) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
