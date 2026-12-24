<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 12 - Raporlama: kayıtlı (özel) raporlar ve otomatik gönderim ayarları. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_saved_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('source', 20);
            $table->string('group_by', 20)->nullable();
            $table->string('measure', 20);
            $table->string('range_key', 10)->default('year');          // 30d | 90d | year | last_year | custom
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('position_id')->nullable();
            $table->string('schedule', 10)->default('none');           // none | weekly | monthly
            $table->json('recipient_user_ids')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'schedule']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DatabaseContext::enableRowLevelSecurity('hrm_saved_reports');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hrm_saved_reports');
    }
};
