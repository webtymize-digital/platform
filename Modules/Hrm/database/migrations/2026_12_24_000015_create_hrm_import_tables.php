<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 15 - Entegrasyon: toplu içe aktarma oturumları (satırlar şifreli saklanır, uygulanınca silinir). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('file_name', 190);
            $table->json('headers');
            $table->longText('rows')->nullable();                      // şifreli; uygulanınca ya da vazgeçilince boşaltılır
            $table->unsignedInteger('row_count')->default(0);
            $table->json('mapping')->nullable();                       // alan => sütun sırası
            $table->string('match_by', 20)->default('employee_number'); // employee_number | email | none
            $table->string('mode', 12)->default('create_only');        // create_only | upsert
            $table->string('status', 10)->default('uploaded');         // uploaded | done | discarded
            $table->json('summary')->nullable();                       // uygulama sonucu ve hata listesi
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DatabaseContext::enableRowLevelSecurity('hrm_imports');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hrm_imports');
    }
};
