<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    protected $guarded = [];

    protected $casts = ['capacity_ton' => 'float', 'active' => 'boolean'];

    public function depot(): BelongsTo
    {
        return $this->belongsTo(Depot::class);
    }

    public function regions(): HasMany
    {
        return $this->hasMany(VehicleAllowRegion::class);
    }

    public function allowedTps(): BelongsToMany
    {
        return $this->belongsToMany(Tps::class, 'vehicle_allow_tps');
    }

    public function allowedEndpoints(): BelongsToMany
    {
        return $this->belongsToMany(EndPoint::class, 'vehicle_allow_endpoints');
    }

    /** Human-readable summary of what this vehicle may serve. */
    public function allowSummary(): string
    {
        if ($this->region_mode === 'default') {
            return $this->kota ? 'Default: '.$this->kota : 'Default (city not set)';
        }
        $parts = $this->regions->map(fn ($r) => $r->level === 'provinsi' ? 'All of DKI Jakarta' : ['kota' => 'City', 'kecamatan' => 'District'][$r->level].' '.$r->value)->all();
        $n = $this->allowedTps()->count();
        if ($n) {
            $parts[] = "$n selected TPS";
        }

        return 'Custom: '.($parts ? implode(', ', $parts) : 'empty');
    }
}
