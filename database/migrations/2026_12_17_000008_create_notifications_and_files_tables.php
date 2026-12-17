<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Uygulama içi bildirimler ve ortak dosyalar; ikisi de firmaya bağlı (RLS). */
return new class extends Migration
{
    public function up(): void
    {
        // Laravel'in bildirim tablosu + organization_id
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'notifiable_type', 'notifiable_id', 'read_at']);
        });

        // Ortak dosyalar: dosyanın kendisi diskte organizations/<id>/files/ altında, rastgele adla
        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->nullableMorphs('owner');                 // dosyanın bağlı olduğu kayıt (ör. bir görev); boş = genel
            $table->string('disk', 30);
            $table->string('path');
            $table->string('original_name');
            $table->unsignedBigInteger('size');
            $table->string('mime', 120);
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DatabaseContext::enableRowLevelSecurity('notifications');
            DatabaseContext::enableRowLevelSecurity('files');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
        Schema::dropIfExists('notifications');
    }
};
