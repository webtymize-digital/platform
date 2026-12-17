<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kullanıcı kapasitesi aralıkları ve fiyatları (yönetim panelinden düzenlenir).
 * Fiyatlar ürün başınadır: firmanın ödeyeceği = paket fiyatı × aktif ürün sayısı.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('capacity_tiers', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('min_users');
            $table->unsignedInteger('max_users');
            $table->decimal('monthly_price', 10, 2);   // ürün başına, aylık (TL, KDV hariç)
            $table->decimal('yearly_price', 10, 2);    // ürün başına, yıllık
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('capacity_tier_id')->nullable()->after('organization_id')->constrained()->nullOnDelete();
            $table->string('billing_period', 10)->nullable()->after('capacity_tier_id'); // monthly | yearly
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('capacity_tier_id');
            $table->dropColumn('billing_period');
        });
        Schema::dropIfExists('capacity_tiers');
    }
};
