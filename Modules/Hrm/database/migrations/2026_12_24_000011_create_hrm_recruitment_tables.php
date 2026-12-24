<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 5 - İşe Alım ve Aday Takibi: ilanlar, adaylar, başvurular, görüşmeler, dosyalar. */
return new class extends Migration
{
    private array $tables = ['hrm_job_postings', 'hrm_candidates', 'hrm_applications', 'hrm_application_events', 'hrm_interviews', 'hrm_candidate_files'];

    public function up(): void
    {
        Schema::create('hrm_job_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->foreignId('department_id')->nullable()->constrained('hrm_departments')->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained('hrm_positions')->nullOnDelete();
            $table->text('description')->nullable();
            $table->text('requirements')->nullable();
            $table->string('employment_type', 20)->nullable();
            $table->string('location', 150)->nullable();
            $table->date('posted_at')->nullable();
            $table->date('deadline')->nullable();
            $table->string('status', 10)->default('draft');               // draft | open | paused | closed
            $table->unsignedSmallInteger('openings')->default(1);
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        Schema::create('hrm_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('email', 191)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('source', 60)->nullable();                     // başvuru kaynağı
            $table->text('experience')->nullable();
            $table->text('education')->nullable();
            $table->text('skills')->nullable();
            $table->text('notes')->nullable();                            // genel aday notları
            $table->string('tags', 255)->nullable();                      // virgülle ayrılmış etiketler
            $table->unsignedTinyInteger('rating')->nullable();            // 1-5 genel değerlendirme
            $table->date('retention_until')->nullable();                  // saklama süresi sonu
            $table->timestamp('anonymized_at')->nullable();
            $table->foreignId('employee_id')->nullable()->constrained('hrm_employees')->nullOnDelete();   // personele dönüştürüldüyse
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'last_name']);
            $table->index(['organization_id', 'retention_until']);
        });

        Schema::create('hrm_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained('hrm_candidates')->cascadeOnDelete();
            $table->foreignId('posting_id')->nullable()->constrained('hrm_job_postings')->nullOnDelete();   // boşsa aday havuzunda
            $table->string('stage', 20)->default('basvuru');
            $table->string('outcome', 10)->default('open');               // open | hired | rejected | withdrawn
            $table->string('reject_reason', 255)->nullable();
            $table->date('applied_at');
            $table->date('closed_at')->nullable();
            $table->text('offer_amount')->nullable();                     // şifreli (encrypted cast)
            $table->date('offer_date')->nullable();
            $table->string('offer_note', 255)->nullable();
            $table->string('offer_status', 10)->nullable();               // pending | accepted | declined
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'stage']);
            $table->index(['organization_id', 'posting_id']);
            $table->index(['organization_id', 'candidate_id']);
        });

        Schema::create('hrm_application_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained('hrm_applications')->cascadeOnDelete();
            $table->string('from_stage', 20)->nullable();
            $table->string('to_stage', 20);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('hrm_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained('hrm_applications')->cascadeOnDelete();
            $table->foreignId('interviewer_id')->nullable()->constrained('hrm_employees')->nullOnDelete();
            $table->dateTime('scheduled_at');
            $table->string('location', 150)->nullable();
            $table->text('notes')->nullable();
            $table->string('result', 10)->default('pending');             // pending | positive | negative
            $table->timestamp('reminded_at')->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'scheduled_at']);
        });

        Schema::create('hrm_candidate_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained('hrm_candidates')->cascadeOnDelete();
            $table->unsignedBigInteger('file_id');
            $table->string('title', 150);
            $table->boolean('is_resume')->default(false);
            $table->unsignedBigInteger('uploaded_by_user_id')->nullable();
            $table->timestamps();
        });

        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('candidate_retention_months')->default(24);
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
            $table->dropColumn('candidate_retention_months');
        });

        foreach (array_reverse($this->tables) as $t) {
            Schema::dropIfExists($t);
        }
    }
};
