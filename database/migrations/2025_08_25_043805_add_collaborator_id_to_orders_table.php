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
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('collaborator_id')->nullable()->constrained()->onDelete('set null');
            $table->decimal('ctv_price', 10, 2)->nullable(); // Giá dành cho CTV
            $table->decimal('commission_amount', 10, 2)->default(0); // Số tiền hoa hồng
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['collaborator_id']);
            $table->dropColumn(['collaborator_id', 'ctv_price', 'commission_amount']);
        });
    }
};
