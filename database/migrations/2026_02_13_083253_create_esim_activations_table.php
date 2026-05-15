<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('esim_activations', function (Blueprint $table) {
            $table->id();
            $table->string('iccid')->unique()->index();
            $table->string('redemption_code')->nullable();
            $table->string('product_name')->nullable();
            $table->string('partner_order_code')->nullable()->index();
            $table->foreignId('order_id')->nullable()->constrained('orders')->onDelete('cascade');
            $table->string('order_code')->nullable()->index();
            $table->foreignId('collaborator_id')->nullable()->constrained('collaborators')->onDelete('set null');
            $table->string('customer_email')->nullable();
            $table->string('customer_phone')->nullable();
            $table->enum('status', ['pending', 'activated', 'expired', 'cancelled'])->default('pending');
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('raw_data')->nullable(); // Lưu toàn bộ response từ API
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('esim_activations');
    }
};
