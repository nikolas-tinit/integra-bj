<?php

// database/migrations/xxxx_xx_xx_xxxxxx_create_zoppy_customers_map_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('zoppy_customers_map', function (Blueprint $table) {
            $table->id();
            $table->string('external_id')->unique();
            $table->string('zoppy_id')->nullable()->index();
            $table->json('last_payload')->nullable();
            $table->char('last_payload_hash', 64)->nullable()->index();
            $table->enum('status', ['pending','synced','error'])->default('pending')->index();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('zoppy_customers_map');
    }
};
