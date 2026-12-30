<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Performans Göstergeleri: form artık bir departmana bağlı gösterge setidir; maddeler öz ya da yönetici değerlendirmesine aittir.
 * Dönem bir departman ve tek bir değerlendirme türü içindir. Puan 0-100 arasıdır (eski 1-5 puanlar 20 ile çarpılarak taşınır).
 * Hedef tabloları bu sürümde kullanılmaz; veri silinmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrm_review_forms', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('organization_id')->constrained('hrm_departments')->nullOnDelete();
        });

        Schema::table('hrm_review_form_items', function (Blueprint $table) {
            $table->string('kind', 8)->default('both');          // self | manager | both (eski kayıtlar: both)
            $table->timestamp('archived_at')->nullable();        // puanlanmış madde silinmek yerine arşivlenir
        });

        Schema::table('hrm_review_cycles', function (Blueprint $table) {
            $table->string('type', 8)->default('both');          // self | manager | both (eski dönemler: both)
            $table->foreignId('department_id')->nullable()->after('form_id')->constrained('hrm_departments')->nullOnDelete();
        });

        Schema::table('hrm_reviews', function (Blueprint $table) {
            $table->decimal('score', 6, 2)->nullable()->change();
        });

        // Eski 1-5 ölçeği 0-100 ölçeğine taşınır (yalnızca bu geçişte çalışır)
        DB::table('hrm_review_answers')->where('score', '<=', 5)->update(['score' => DB::raw('score * 20')]);
        DB::table('hrm_reviews')->whereNotNull('score')->where('score', '<=', 5)->update(['score' => DB::raw('score * 20')]);
    }

    public function down(): void
    {
        Schema::table('hrm_review_cycles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropColumn('type');
        });
        Schema::table('hrm_review_form_items', function (Blueprint $table) {
            $table->dropColumn(['kind', 'archived_at']);
        });
        Schema::table('hrm_review_forms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
        });
    }
};
