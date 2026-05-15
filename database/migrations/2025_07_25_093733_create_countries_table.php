<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('main_name');      // Display name
            $table->string('name');
            $table->string('cca2')->nullable();      // ISO 3166-1 alpha-2 code
            $table->string('cca3')->nullable();      // ISO 3166-1 alpha-3 code
            $table->string('region')->nullable();    // Geographical region
            $table->string('subregion')->nullable(); // Geographical subregion
            $table->string('emoji')->nullable();     // Country flag emoji
            $table->string('flag_url')->nullable();  // URL to country flag image
            $table->integer('count_search')->default(0);  // count search
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('countries');
    }
};
