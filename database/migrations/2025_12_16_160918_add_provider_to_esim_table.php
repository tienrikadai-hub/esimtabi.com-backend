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
            $table->string('telecommunication_provider')
                  ->nullable()
                  ->comment('Telecommunication Provider');

            $table->string('network_type')
                  ->nullable()
                  ->comment('Network Type (4G, 5G, LTE)');

            $table->string('apn')
                  ->nullable()
                  ->comment('Access Point Name');

            $table->string('roaming_carrier')
                  ->nullable()
                  ->comment('Roaming Carrier');

            $table->text('coverage_area')
                  ->nullable()
                  ->comment('Coverage Area');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('esims', function (Blueprint $table) {
            $table->dropColumn([
                'telecommunication_provider',
                'network_type',
                'apn',
                'roaming_carrier',
                'coverage_area',
            ]);
        });
    }
};
