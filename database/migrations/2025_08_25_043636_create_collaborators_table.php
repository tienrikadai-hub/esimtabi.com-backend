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
        Schema::create('collaborators', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('phone')->nullable();
            $table->string('company_name')->nullable();
            $table->text('address')->nullable();
            $table->decimal('commission_rate', 5, 2)->default(0); // Tỷ lệ hoa hồng %
            $table->decimal('wallet_balance', 15, 2)->default(0); // Số dư ví
            $table->decimal('discount_rate', 5, 2)->default(0); // Tỷ lệ chiết khấu %
            $table->enum('status', ['active', 'inactive', 'suspended'])->default('active');
            $table->enum('payment_method', ['prepaid', 'postpaid'])->default('prepaid'); // Trả trước/sau
            $table->decimal('credit_limit', 15, 2)->default(0); // Hạn mức tín dụng
            $table->string('bank_account')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('tax_code')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('collaborators');
    }
};
