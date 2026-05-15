<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExcelsEsimData extends Model
{
    use HasFactory;

    protected $table = 'excels_esim_data';

    protected $fillable = [
        'qr',
        'code',
        'package_code',
        'date_of_issue',
        'is_buy',
    ];
}
