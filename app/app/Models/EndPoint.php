<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EndPoint extends Model
{
    protected $guarded = [];

    protected $casts = ['lat' => 'float', 'lon' => 'float'];
}
