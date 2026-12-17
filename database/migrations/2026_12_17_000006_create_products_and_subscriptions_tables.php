<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ürün kataloğu, firma aboneliği (ürün kalemleri ve süreleri) ve kullanıcıların ürün erişimi.
 * Kapasite fiyat aralıkları (capacity_tiers) ödeme adımında eklenecek.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();          // projects | crm | hrm
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::table('products')->insert([
            ['key' => 'projects', 'name' => 'Proje Yönetimi', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'crm', 'name' => 'CRM', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'hrm', 'name' => 'İnsan Kaynakları', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Firmanın tek abonelik kaydı
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Abonelikteki her ürün kendi süresini taşır
        Schema::create('subscription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('product_key', 30);
            $table->date('starts_at');
            $table->date('ends_at')->nullable();             // boş = süresiz
            $table->string('status', 20)->default('active');  // active | cancelled
            $table->timestamps();

            $table->foreign('product_key')->references('key')->on('products');
            $table->unique(['subscription_id', 'product_key']);
        });

        // Kullanıcının ürün erişimi ve ürün rolü
        Schema::create('product_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->string('product_key', 30);
            $table->string('role', 20)->default('staff');     // manager | staff | viewer
            $table->timestamps();

            $table->foreign('product_key')->references('key')->on('products');
            $table->unique(['membership_id', 'product_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['subscriptions', 'subscription_items', 'product_access'] as $table) {
                DatabaseContext::enableRowLevelSecurity($table);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_access');
        Schema::dropIfExists('subscription_items');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('products');
    }
};
