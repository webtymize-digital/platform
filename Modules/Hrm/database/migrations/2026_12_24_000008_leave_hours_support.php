<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Saatli izin (gün sayısı 2 ondalık, başlangıç/bitiş saati) ve başka sistemden aktarılan kayıtlar için kaynak izi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrm_leave_requests', function (Blueprint $table) {
            $table->decimal('days', 5, 2)->change();
            $table->string('start_time', 5)->nullable()->after('day_part');
            $table->string('end_time', 5)->nullable()->after('start_time');
            $table->string('import_ref', 40)->nullable();           // başka sistemden aktarılan kaydın kaynağı (tekrar çalışınca çiftlenmesin)
            $table->index(['organization_id', 'import_ref']);
        });

        Schema::table('hrm_employees', function (Blueprint $table) {
            $table->string('import_ref', 40)->nullable();
            $table->index(['organization_id', 'import_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('hrm_employees', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'import_ref']);
            $table->dropColumn('import_ref');
        });

        Schema::table('hrm_leave_requests', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'import_ref']);
            $table->dropColumn(['start_time', 'end_time', 'import_ref']);
            $table->decimal('days', 5, 1)->change();
        });
    }
};
