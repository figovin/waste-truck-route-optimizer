<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RunRoute extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['stops' => 'array', 'depot' => 'array', 'endpoint' => 'array', 'geometry' => 'array'];

    /** Visiting order including the trip back to the depot: depot → stops → end point → depot. */
    public function waypoints(): array
    {
        $pts = [[$this->depot['lat'], $this->depot['lon']]];
        foreach ($this->stops as $s) {
            $pts[] = [$s['lat'], $s['lon']];
        }
        $pts[] = [$this->endpoint['lat'], $this->endpoint['lon']];
        $pts[] = $pts[0];

        return $pts;
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }
}
