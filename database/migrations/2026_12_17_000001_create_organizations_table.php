<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('subdomain', 30)->unique();
            $table->string('status', 20)->default('active'); // active | suspended
            $table->unsignedInteger('user_capacity')->default(5);
            $table->json('theme')->nullable();    // logo, renkler
            $table->json('settings')->nullable(); // işletme ayarları
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
