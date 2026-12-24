<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modül 15 - Entegrasyon (2. parça): API anahtarları, webhook'lar ve teslim kayıtları. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('prefix', 16);                              // ekranda tanımak için; anahtarın kendisi saklanmaz
            $table->string('key_hash', 64)->unique();                  // sha256
            $table->json('scopes');
            $table->boolean('include_contact')->default(false);        // e-posta ve telefon alanlarını da döndürür
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->unsignedBigInteger('request_count')->default(0);
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'revoked_at']);
        });

        Schema::create('hrm_webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('url', 500);
            $table->text('secret');                                    // şifreli; imza için gerekir
            $table->json('events');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('failure_streak')->default(0);     // art arda başarısız teslim sayısı
            $table->string('disabled_reason', 160)->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'is_active']);
        });

        Schema::create('hrm_webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('webhook_id')->constrained('hrm_webhooks')->cascadeOnDelete();
            $table->string('event', 40);
            $table->json('payload');
            $table->string('status', 10)->default('pending');          // pending | success | failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('error', 190)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'webhook_id', 'id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['hrm_api_keys', 'hrm_webhooks', 'hrm_webhook_deliveries'] as $t) {
                DatabaseContext::enableRowLevelSecurity($t);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hrm_webhook_deliveries');
        Schema::dropIfExists('hrm_webhooks');
        Schema::dropIfExists('hrm_api_keys');
    }
};
