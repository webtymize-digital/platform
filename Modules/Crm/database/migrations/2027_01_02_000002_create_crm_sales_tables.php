<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** CRM satış tabloları: potansiyeller, satış hatları (pipeline), aşamalar ve fırsatlar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_options', function (Blueprint $table) {
            // Potansiyel durumlarında özel anlam: converted (çevrildi) ya da dead (ölü)
            $table->string('flag', 20)->nullable()->after('name');
        });

        Schema::create('crm_pipelines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('crm_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pipeline_id')->constrained('crm_pipelines')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('kind', 10)->default('open'); // open | won | lost
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['organization_id', 'pipeline_id', 'position']);
        });

        Schema::create('crm_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100)->nullable();
            $table->string('company_name', 200)->nullable();
            $table->string('email', 200)->nullable();
            $table->string('phone', 60)->nullable();
            $table->foreignId('source_id')->nullable()->constrained('crm_options')->nullOnDelete();
            $table->foreignId('status_id')->nullable()->constrained('crm_options')->nullOnDelete();
            $table->foreignId('owner_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('created_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->json('labels')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->unsignedBigInteger('converted_contact_id')->nullable();
            $table->unsignedBigInteger('converted_company_id')->nullable();
            $table->unsignedBigInteger('converted_opportunity_id')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status_id']);
            $table->index(['organization_id', 'owner_membership_id']);
        });

        Schema::create('crm_opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 200);
            $table->foreignId('pipeline_id')->constrained('crm_pipelines')->restrictOnDelete();
            $table->foreignId('stage_id')->constrained('crm_stages')->restrictOnDelete();
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('currency', 3)->default('TRY');
            $table->date('expected_close_date')->nullable();
            $table->foreignId('company_id')->nullable()->constrained('crm_companies')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('crm_contacts')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('crm_leads')->nullOnDelete();
            $table->foreignId('owner_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('created_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'pipeline_id', 'stage_id']);
            $table->index(['organization_id', 'owner_membership_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['crm_pipelines', 'crm_stages', 'crm_leads', 'crm_opportunities'] as $tableName) {
                DatabaseContext::enableRowLevelSecurity($tableName);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_opportunities');
        Schema::dropIfExists('crm_leads');
        Schema::dropIfExists('crm_stages');
        Schema::dropIfExists('crm_pipelines');
        Schema::table('crm_options', fn (Blueprint $t) => $t->dropColumn('flag'));
    }
};
