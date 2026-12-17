<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tps extends Model
{
    protected $table = 'tps';

    protected $guarded = [];

    protected $casts = ['lat' => 'float', 'lon' => 'float', 'demand_ton' => 'float', 'is_transit' => 'boolean'];
}
