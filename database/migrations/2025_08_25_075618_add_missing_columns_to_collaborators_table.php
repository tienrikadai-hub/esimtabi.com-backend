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
        Schema::table('collaborators', function (Blueprint $table) {
            $table->string('code')->unique()->after('email'); // Mã CTV duy nhất
            $table->text('bank_info')->nullable()->after('bank_name'); // Thông tin ngân hàng
            $table->text('notes')->nullable()->after('tax_code'); // Ghi chú
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('collaborators', function (Blueprint $table) {
            $table->dropColumn(['code', 'bank_info', 'notes']);
        });
    }
};
