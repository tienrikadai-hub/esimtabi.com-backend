<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bc_esim_callbacks', function (Blueprint $table) {
            $table->id();
            $table->string('callback_type', 20)->default('N009');
            $table->string('channel_order_id', 100)->nullable();
            $table->string('order_id', 100)->nullable();
            $table->string('iccid', 50)->nullable();
            $table->text('lpa_code')->nullable();
            $table->text('qr_code')->nullable();
            $table->json('raw_data');
            $table->boolean('processed')->default(false);
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('iccid');
            $table->index('channel_order_id');
            $table->index('processed');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bc_esim_callbacks');
    }
};
