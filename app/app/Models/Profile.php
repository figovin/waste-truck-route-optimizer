<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Profile extends Model
{
    protected $guarded = [];

    protected $casts = ['settings' => 'array', 'is_default' => 'boolean'];

    public function overrides(): HasMany
    {
        return $this->hasMany(ProfileOverride::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(Run::class);
    }

    public function setting(string $key): mixed
    {
        return ($this->settings ?? [])[$key] ?? config("fleet.default_settings.$key");
    }
}
