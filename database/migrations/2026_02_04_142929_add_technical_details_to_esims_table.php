<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('esims', function (Blueprint $table) {
            $table->boolean('is_voice_sms_supported')->default(false)->after('product_price');
            $table->text('voice_sms_details')->nullable()->after('is_voice_sms_supported');
            $table->text('apn_config_manual')->nullable()->after('voice_sms_details');
            $table->text('carrier_name')->nullable()->after('apn_config_manual');
            $table->json('supported_countries')->nullable()->after('carrier_name');
            $table->text('important_notes')->nullable()->after('supported_countries');
            $table->text('data_reset_policy')->nullable()->after('important_notes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('esims', function (Blueprint $table) {
            $table->dropColumn([
                'is_voice_sms_supported',
                'voice_sms_details',
                'apn_config_manual',
                'carrier_name',
                'supported_countries',
                'important_notes',
                'data_reset_policy'
            ]);
        });
    }
};
