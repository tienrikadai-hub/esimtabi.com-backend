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
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('description')->nullable();
            $table->enum('type', ['percentage', 'fixed']);
            $table->decimal('value_percent', 10, 2)->default(0); // Giá trị giảm giá (% hoặc số tiền cố định)
            $table->integer('value_fixed')->default(0); // Giá trị giảm giá (% hoặc số tiền cố định)
            $table->integer('min_order_amount')->default(0); // Giá trị đơn hàng tối thiểu
            $table->integer('max_uses')->default(0); // 0 = không giới hạn
            $table->integer('used_count')->default(0); // Số lần đã sử dụng
            $table->dateTime('start_date')->nullable();
            $table->dateTime('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vouchers');
    }
};
