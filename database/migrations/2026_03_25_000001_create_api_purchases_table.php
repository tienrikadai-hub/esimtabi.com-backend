<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_purchases', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('esim_id')->comment('FK → esims.id');
            $table->string('order_code', 50)->comment('Mã đơn nội bộ (AP_xxx)');
            $table->string('iccid', 50)->nullable();
            $table->text('qr_code')->nullable();
            $table->text('lpa_code')->nullable();
            $table->string('smdp_address', 255)->nullable();
            $table->string('activation_code', 255)->nullable();
            $table->text('apple_install_link')->nullable();
            $table->string('supplier', 50)->comment('billionconnect|simplifytrip|joytel_esim');
            $table->string('api_order_id', 100)->nullable()->comment('Order ID từ nhà cung cấp');
            $table->json('api_response')->nullable()->comment('Raw response để debug');
            $table->enum('status', ['pending', 'purchased', 'imported', 'failed'])->default('pending');
            $table->timestamp('purchased_at')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->string('target_package_code', 100)->nullable()->comment('Package code khi import vào fixed');
            $table->timestamps();

            $table->index('order_code');
            $table->index('iccid');
            $table->index('status');
            $table->index('esim_id');
            $table->index('supplier');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_purchases');
    }
};
