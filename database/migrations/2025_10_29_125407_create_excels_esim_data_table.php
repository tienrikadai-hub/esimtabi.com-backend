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
        Schema::create('excels_esim_data', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->longText('qr');
            $table->longText('code');
            $table->longText('package_code');
            $table->string('date_of_issue')->nullable();
            $table->boolean('is_buy')->default(false);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('excels_esim_data');
    }
};
