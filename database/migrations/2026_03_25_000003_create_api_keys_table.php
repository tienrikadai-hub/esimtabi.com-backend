<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->string('project_name', 50)->comment('4gmami|esimjp|esimb2b');
            $table->string('api_key', 64)->unique();
            $table->boolean('is_active')->default(true);
            $table->integer('rate_limit_per_min')->default(100);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('api_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_keys');
    }
};
