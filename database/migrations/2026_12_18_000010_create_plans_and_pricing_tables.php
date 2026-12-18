<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fiyatlandırma modeli (Gökhan Bey'in kararları, 18.12.2026):
 *  - Üç kapasite paketi: Başlangıç (5 kullanıcı, 2 GB), Business (10, 5 GB), Pro (20, 15 GB).
 *    Kullanıcı ve depolama işletme genelinde ortaktır, ürün başına değildir.
 *  - Her ürünün her paket için ayrı aylık ve yıllık fiyatı vardır (KDV dahil, %20).
 *  - Birden fazla ürün birlikte alınırsa panelden tanımlanan indirimli toplam fiyat uygulanır
 *    (ürün kombinasyonu × paket × dönem).
 *  - Fatura bilgileri: bireysel veya kurumsal. Ödeme altyapısı (Paddle) sonra bağlanacak.
 * Önceki "kapasite aralığı" tablosu (capacity_tiers) bu modelle değiştirilir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();               // baslangic | business | pro
            $table->string('name', 60);
            $table->unsignedInteger('max_users');
            $table->unsignedInteger('storage_mb');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::table('plans')->insert([
            ['key' => 'baslangic', 'name' => 'Başlangıç', 'max_users' => 5, 'storage_mb' => 2048, 'sort' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'business', 'name' => 'Business', 'max_users' => 10, 'storage_mb' => 5120, 'sort' => 2, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'pro', 'name' => 'Pro', 'max_users' => 20, 'storage_mb' => 15360, 'sort' => 3, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Ürün × paket fiyatı (KDV dahil, TL)
        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('product_key', 30);
            $table->decimal('monthly_price', 10, 2)->nullable();
            $table->decimal('yearly_price', 10, 2)->nullable();
            $table->timestamps();

            $table->foreign('product_key')->references('key')->on('products')->cascadeOnDelete();
            $table->unique(['plan_id', 'product_key']);
        });

        // Birlikte alım (paket) fiyatı: ürün kombinasyonu × paket, aylık ve yıllık ayrı (KDV dahil)
        Schema::create('bundle_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('product_keys', 200);                 // sıralı, virgülle: "crm,hrm"
            $table->decimal('monthly_price', 10, 2)->nullable();
            $table->decimal('yearly_price', 10, 2)->nullable();
            $table->timestamps();

            $table->unique(['plan_id', 'product_keys']);
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->unsignedInteger('storage_mb')->default(2048)->after('user_capacity');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('capacity_tier_id');
            $table->foreignId('plan_id')->nullable()->after('organization_id')->constrained()->nullOnDelete();
        });

        Schema::dropIfExists('capacity_tiers');

        // Fatura bilgileri (firma başına bir kayıt)
        Schema::create('billing_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('type', 12);                          // individual | corporate
            $table->string('first_name', 80)->nullable();
            $table->string('last_name', 80)->nullable();
            $table->string('company_title', 200)->nullable();
            $table->string('tax_number', 10)->nullable();        // VKN
            $table->string('tax_office', 100)->nullable();
            $table->string('city', 60);
            $table->string('district', 60);
            $table->string('address', 500);
            $table->string('postal_code', 10);
            $table->string('country', 60)->nullable();
            $table->string('email', 254);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DatabaseContext::enableRowLevelSecurity('billing_profiles');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_profiles');
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropConstrainedForeignId('plan_id'));
        Schema::table('organizations', fn (Blueprint $t) => $t->dropColumn('storage_mb'));
        Schema::dropIfExists('bundle_prices');
        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('plans');
    }
};
