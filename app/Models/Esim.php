<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Esim extends Model
{
    protected $fillable = [
        'wmproduct_id',
        'product_id',
        'product_name',
        'product_name_lang',
        'product_region',
        'product_type',
        'product_price',
        'product_c_price',
        'ctv_price',
        'ctv_commission_rate',
        'csight',
        'le_sim',
        'is_buy',
        'supplier',
        'product_name_vi',
        'count_buy',
        'is_physical_sim',
        'days',
        'is_show_on_ctv',
        'is_fixed',
        'ctv_name_vi',
        'is_voice_sms_supported',
        'voice_sms_details',
        'apn_config_manual',
        'carrier_name',
        'supported_countries',
        'important_notes',
        'data_reset_policy',
        'is_bestseller',
        'bestseller_order',
        'bc_day_tiers',
    ];


    protected $casts = [
        'le_sim' => 'boolean',
        'is_buy' => 'boolean',
        'product_price' => 'integer',
        'product_c_price' => 'integer',
        'ctv_price' => 'integer',
        'ctv_commission_rate' => 'integer',
        'is_physical_sim' => 'boolean',
        'days' => 'integer',
        'is_show_on_ctv' => 'boolean',
        'is_fixed' => 'boolean',
        'is_voice_sms_supported' => 'boolean',
        'supported_countries' => 'json',
        'is_bestseller' => 'boolean',
        'bestseller_order' => 'integer',
        'bc_day_tiers' => 'json',
    ];


    protected $hidden = ['is_buy'];

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Get the region associated with this eSIM
     */
    public function region()
    {
        return $this->belongsTo(Region::class, 'product_region', 'plan_name');
    }
}
