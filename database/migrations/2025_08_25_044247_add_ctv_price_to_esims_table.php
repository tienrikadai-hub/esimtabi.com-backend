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
        Schema::table('esims', function (Blueprint $table) {
            $table->decimal('ctv_price', 10, 2)->nullable()->after('product_c_price'); // Giá dành cho CTV
            $table->decimal('ctv_commission_rate', 5, 2)->nullable()->after('ctv_price'); // Tỷ lệ hoa hồng cho CTV
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('esims', function (Blueprint $table) {
            $table->dropColumn(['ctv_price', 'ctv_commission_rate']);
        });
    }
};
