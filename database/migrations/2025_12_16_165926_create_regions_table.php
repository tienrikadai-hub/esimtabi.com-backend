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
        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->string('name');
            $table->string('total_esim');
            $table->string('plan_name')->nullable();
            $table->string('prepaid_card')->nullable();
            $table->string('local_source')->nullable();
            $table->string('telecommunication_providers')->nullable();
            $table->string('network_types')->nullable();
            $table->string('apn')->nullable();
            $table->string('roaming_carrier')->nullable();
            $table->text('coverage_area')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('regions');
    }
};
