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
            //
            $table->boolean('is_show_jp')->default(false);
            $table->integer('jp_price')->nullable();
            $table->string('jp_name')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('esims', function (Blueprint $table) {
            //
        });
    }
};
