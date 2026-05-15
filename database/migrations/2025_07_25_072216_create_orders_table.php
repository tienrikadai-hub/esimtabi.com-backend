<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_code')->unique();
            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('partner_order_code')->nullable();
            $table->json('esim_info')->nullable();
            $table->string('payment_url')->nullable();
            $table->integer('total_price');
            $table->enum('status', ['pending', 'paid', 'activated', 'failed'])->default('pending');
            $table->json('payment_info')->nullable();
            $table->json('product_list')->nullable();
            $table->json('partner_payload')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
