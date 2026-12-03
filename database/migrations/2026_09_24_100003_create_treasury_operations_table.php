<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treasury_operations', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key')->unique();
            $table->string('action');
            $table->string('request_hash', 64);
            $table->string('nowpayments_id')->nullable();
            $table->foreignId('super_admin_id')->constrained('super_admins');
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treasury_operations');
    }
};
