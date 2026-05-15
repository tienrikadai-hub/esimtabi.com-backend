<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    protected $fillable = [
        'main_name',
        'name',
        'cca2',
        'cca3',
        'region',
        'subregion',
        'emoji',
        'flag_url',
        'count_search',
        'slug'
    ];
}

