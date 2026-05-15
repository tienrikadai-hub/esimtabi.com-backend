<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('esims', function (Blueprint $table) {
            if (!Schema::hasColumn('esims', 'days')) {
                $table->integer('days')->nullable()->after('supplier')
                    ->comment('Số ngày sử dụng (dùng cho BC tiers, Joytel eSIM)');
            }
        });
    }

    public function down(): void
    {
        Schema::table('esims', function (Blueprint $table) {
            $table->dropColumn('days');
        });
    }
};
