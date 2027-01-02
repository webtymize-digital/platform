<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** CRM Duyurular ve okundu bilgisi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('body');
            $table->unsignedBigInteger('image_file_id')->nullable();
            $table->timestamp('publish_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('created_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'publish_at']);
        });

        Schema::create('crm_announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('announcement_id')->constrained('crm_announcements')->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->timestamp('read_at')->useCurrent();

            $table->unique(['announcement_id', 'membership_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['crm_announcements', 'crm_announcement_reads'] as $table) {
                DatabaseContext::enableRowLevelSecurity($table);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_announcement_reads');
        Schema::dropIfExists('crm_announcements');
    }
};
