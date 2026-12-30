<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kanboard aktarımı: eski kayıt numarası (tekrar aktarımda çift kayıt olmasın), etiketler ve eşleşmeyen kişilerin adları. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects_projects', function (Blueprint $table) {
            $table->unsignedInteger('kanboard_id')->nullable();
            $table->unique(['organization_id', 'kanboard_id']);
        });
        Schema::table('projects_tasks', function (Blueprint $table) {
            $table->unsignedInteger('kanboard_id')->nullable();
            $table->json('labels')->nullable();            // etiketler (ör. kişi adı, durum)
            $table->json('legacy_files')->nullable();      // Kanboard'daki ek dosya adları (dosyalar aktarılmaz)
            $table->string('legacy_assignee', 120)->nullable();   // Kanboard'da atanan, ama bu firmada eşleşen kullanıcısı yok
            $table->unique(['organization_id', 'kanboard_id']);
        });
        Schema::table('projects_subtasks', function (Blueprint $table) {
            $table->unsignedInteger('kanboard_id')->nullable();
        });
        Schema::table('projects_comments', function (Blueprint $table) {
            $table->unsignedInteger('kanboard_id')->nullable();
            $table->string('legacy_author', 120)->nullable();     // eşleşmeyen yazarın adı
            $table->unique(['organization_id', 'kanboard_id']);
        });
    }

    public function down(): void
    {
        Schema::table('projects_comments', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'kanboard_id']);
            $table->dropColumn(['kanboard_id', 'legacy_author']);
        });
        Schema::table('projects_subtasks', fn (Blueprint $table) => $table->dropColumn('kanboard_id'));
        Schema::table('projects_tasks', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'kanboard_id']);
            $table->dropColumn(['kanboard_id', 'labels', 'legacy_files', 'legacy_assignee']);
        });
        Schema::table('projects_projects', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'kanboard_id']);
            $table->dropColumn('kanboard_id');
        });
    }
};
