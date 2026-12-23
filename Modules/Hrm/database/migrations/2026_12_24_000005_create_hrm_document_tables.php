<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 7 - Belge Yönetimi: kategoriler, personel belgeleri (sürümlü) ve erişim geçmişi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_document_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('is_sensitive')->default(false);   // yalnızca "hassas belge" yetkisi olan görür
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('hrm_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('hrm_document_categories')->restrictOnDelete();
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->unsignedBigInteger('file_id')->nullable();           // Core dosya kaydı (files)
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->date('renew_at')->nullable();
            $table->boolean('is_current')->default(true);                // yeni sürüm yüklenince eskisi false olur
            $table->unsignedBigInteger('replaces_id')->nullable();       // önceki sürüm
            $table->unsignedBigInteger('uploaded_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'employee_id', 'is_current']);
            $table->index(['organization_id', 'expires_at']);
        });

        // Belge silinse de kim ne zaman indirdi kaydı kalır (başlık ve personel adı o günkü haliyle)
        Schema::create('hrm_document_accesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('document_title', 150);
            $table->string('employee_name', 170)->nullable();
            $table->string('action', 12);                                // upload | download | version | delete
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'created_at']);
        });

        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->boolean('document_defaults_seeded')->default(false);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['hrm_document_categories', 'hrm_documents', 'hrm_document_accesses'] as $table) {
                DatabaseContext::enableRowLevelSecurity($table);
            }
        }
    }

    public function down(): void
    {
        Schema::table('hrm_settings', function (Blueprint $table) {
            $table->dropColumn('document_defaults_seeded');
        });
        Schema::dropIfExists('hrm_document_accesses');
        Schema::dropIfExists('hrm_documents');
        Schema::dropIfExists('hrm_document_categories');
    }
};
