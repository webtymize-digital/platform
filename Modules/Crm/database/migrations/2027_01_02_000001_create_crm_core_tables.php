<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** CRM çekirdeği: ayar listeleri (kategori, sektör), şirketler ve kişiler. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('name', 120);
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'type', 'name']);
        });

        Schema::create('crm_companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 200);
            $table->foreignId('category_id')->nullable()->constrained('crm_options')->nullOnDelete();
            $table->foreignId('sector_id')->nullable()->constrained('crm_options')->nullOnDelete();
            $table->string('website', 200)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('email', 200)->nullable();
            $table->string('country', 80)->nullable();
            $table->string('city', 80)->nullable();
            $table->text('address')->nullable();
            $table->foreignId('owner_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('created_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->json('labels')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'name']);
            $table->index(['organization_id', 'owner_membership_id']);
        });

        Schema::create('crm_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100)->nullable();
            $table->foreignId('company_id')->nullable()->constrained('crm_companies')->nullOnDelete();
            $table->string('position', 120)->nullable();
            $table->string('email', 200)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('alt_contact', 200)->nullable();
            $table->string('country', 80)->nullable();
            $table->string('city', 80)->nullable();
            $table->text('address')->nullable();
            $table->foreignId('owner_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('created_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->json('labels')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'first_name', 'last_name']);
            $table->index(['organization_id', 'company_id']);
            $table->index(['organization_id', 'owner_membership_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['crm_options', 'crm_companies', 'crm_contacts'] as $tableName) {
                DatabaseContext::enableRowLevelSecurity($tableName);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_contacts');
        Schema::dropIfExists('crm_companies');
        Schema::dropIfExists('crm_options');
    }
};
