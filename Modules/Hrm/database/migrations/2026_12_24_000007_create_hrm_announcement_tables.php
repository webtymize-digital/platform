<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 13 - Duyurular ve okundu bilgisi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('body');
            $table->foreignId('department_id')->nullable()->constrained('hrm_departments')->nullOnDelete();   // boş = bütün personel
            $table->unsignedBigInteger('image_file_id')->nullable();
            $table->timestamp('publish_at');
            $table->timestamp('expires_at')->nullable();                                                      // son görüntülenme
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'publish_at']);
        });

        Schema::create('hrm_announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('announcement_id')->constrained('hrm_announcements')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->timestamp('read_at')->useCurrent();

            $table->unique(['announcement_id', 'user_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['hrm_announcements', 'hrm_announcement_reads'] as $table) {
                DatabaseContext::enableRowLevelSecurity($table);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hrm_announcement_reads');
        Schema::dropIfExists('hrm_announcements');
    }
};
