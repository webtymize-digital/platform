<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** E-posta davetleri. Kodun kendisi saklanmaz, yalnızca SHA-256 özeti saklanır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 20)->default('member');          // owner | admin | member
            $table->json('product_access')->nullable();              // Core 3'te kullanılacak
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('invited_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('invited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'email']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DatabaseContext::enableRowLevelSecurity('invitations');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
