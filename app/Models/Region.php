<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Region extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'total_esim',
        'plan_name',
        'prepaid_card',
        'local_source',
        'telecommunication_providers',
        'network_types',
        'apn',
        'roaming_carrier',
        'coverage_area',
    ];

    /**
     * Get all eSIMs for this region
     */
    public function esims()
    {
        return $this->hasMany(Esim::class, 'product_region', 'plan_name');
    }
}
