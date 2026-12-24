<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 9 - Eğitim ve Gelişim: kategoriler, eğitimler, katılımcılar, belgeler, sertifikalar, değerlendirme anketi. */
return new class extends Migration
{
    private array $tables = ['hrm_training_categories', 'hrm_trainings', 'hrm_training_participants', 'hrm_training_files', 'hrm_certificates', 'hrm_training_surveys'];

    public function up(): void
    {
        Schema::create('hrm_training_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('hrm_trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('hrm_training_categories')->nullOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->date('start_date');
            $table->string('start_time', 5)->nullable();
            $table->decimal('duration_hours', 6, 1)->nullable();
            $table->string('location', 160)->nullable();
            $table->string('trainer_type', 10)->default('internal');      // internal | external
            $table->string('trainer_name', 120)->nullable();
            $table->text('trainer_info')->nullable();                      // firma, iletişim, özgeçmiş notu
            $table->string('status', 10)->default('planned');             // planned | completed | cancelled
            $table->boolean('is_mandatory')->default(false);
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'start_date']);
        });

        Schema::create('hrm_training_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('training_id')->constrained('hrm_trainings')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->cascadeOnDelete();
            $table->string('attendance', 10)->default('pending');          // pending | attended | absent
            $table->boolean('completed')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('assigned_by_user_id')->nullable();
            $table->timestamps();

            $table->unique(['training_id', 'employee_id']);
            $table->index(['organization_id', 'employee_id']);
        });

        Schema::create('hrm_training_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('training_id')->constrained('hrm_trainings')->cascadeOnDelete();
            $table->unsignedBigInteger('file_id');
            $table->string('title', 150);
            $table->unsignedBigInteger('uploaded_by_user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('hrm_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->cascadeOnDelete();
            $table->foreignId('training_id')->nullable()->constrained('hrm_trainings')->nullOnDelete();
            $table->string('title', 160);
            $table->string('issuer', 160)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('valid_until')->nullable();
            $table->unsignedBigInteger('file_id')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('superseded_at')->nullable();                // yenilenmiş sertifika
            $table->timestamp('reminded_at')->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'valid_until']);
            $table->index(['organization_id', 'employee_id']);
        });

        Schema::create('hrm_training_surveys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('training_id')->constrained('hrm_trainings')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->cascadeOnDelete();
            $table->unsignedTinyInteger('content_score');
            $table->unsignedTinyInteger('trainer_score');
            $table->string('comment', 1000)->nullable();
            $table->timestamps();

            $table->unique(['training_id', 'employee_id']);
        });

        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('certificate_reminder_days')->default(30);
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
            $table->dropColumn('certificate_reminder_days');
        });

        foreach (array_reverse($this->tables) as $t) {
            Schema::dropIfExists($t);
        }
    }
};
