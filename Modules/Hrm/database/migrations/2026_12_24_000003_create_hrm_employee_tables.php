<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 1 - Personel: personel kayıtları (kullanıcı hesabından bağımsız) ve değişiklik geçmişi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('employee_number', 30);

            // Kişisel
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->date('birth_date')->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('nationality', 60)->nullable();
            $table->text('national_id')->nullable();               // şifreli saklanır (encrypted cast)
            $table->string('marital_status', 12)->nullable();
            $table->unsignedBigInteger('photo_file_id')->nullable();

            // İletişim
            $table->string('phone', 30)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('emergency_name', 120)->nullable();
            $table->string('emergency_phone', 30)->nullable();

            // İş
            $table->date('hire_date')->nullable();
            $table->foreignId('department_id')->nullable()->constrained('hrm_departments')->restrictOnDelete();
            $table->foreignId('position_id')->nullable()->constrained('hrm_positions')->restrictOnDelete();
            $table->foreignId('job_title_id')->nullable()->constrained('hrm_job_titles')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('hrm_branches')->restrictOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('hrm_employees')->nullOnDelete();
            $table->string('employment_type', 20)->nullable();
            $table->date('probation_end_date')->nullable();
            $table->date('contract_end_date')->nullable();

            // Durum
            $table->string('status', 10)->default('active');       // active | left
            $table->date('left_at')->nullable();
            $table->string('leave_reason', 255)->nullable();
            $table->timestamp('archived_at')->nullable();

            // Kullanıcı hesabı (isteğe bağlı, sonradan bağlanır ya da kaldırılır)
            $table->foreignId('membership_id')->nullable()->constrained('memberships')->nullOnDelete();

            $table->timestamps();

            $table->unique(['organization_id', 'employee_number']);
            $table->unique(['organization_id', 'membership_id']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'department_id']);
        });

        Schema::create('hrm_employee_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->cascadeOnDelete();
            $table->string('field', 20);                           // department | position | job_title | branch | manager | employment_type | status
            $table->string('from_label', 160)->nullable();          // o günkü ad (kayıt sonradan silinse de okunur)
            $table->string('to_label', 160)->nullable();
            $table->date('effective_date');
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('changed_by_user_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['employee_id', 'effective_date']);
        });

        // Personel numarası sayacı (otomatik numara modu)
        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->unsignedInteger('employee_seq')->default(0);
        });

        // Departman yöneticisi: bir kişi birden fazla departmanın yöneticisi olabilir
        Schema::table('hrm_departments', function (Blueprint $table) {
            $table->foreignId('manager_id')->nullable()->constrained('hrm_employees')->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['hrm_employees', 'hrm_employee_histories'] as $table) {
                DatabaseContext::enableRowLevelSecurity($table);
            }
        }
    }

    public function down(): void
    {
        Schema::table('hrm_departments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_id');
        });
        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->dropColumn('employee_seq');
        });
        Schema::dropIfExists('hrm_employee_histories');
        Schema::dropIfExists('hrm_employees');
    }
};
