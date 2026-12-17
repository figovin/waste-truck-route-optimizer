<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProfileOverride extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['value' => 'array'];
}
