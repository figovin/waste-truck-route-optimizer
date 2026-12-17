<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Run extends Model
{
    protected $guarded = [];

    protected $casts = [
        'scope' => 'array', 'options' => 'array', 'summary' => 'array', 'meta' => 'array',
        'trace' => 'array', 'unserved' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime',
    ];

    public const METHODS = [
        'greedy' => 'Greedy Nearest Neighbour',
        'lns_sa' => 'LNS + Simulated Annealing',
        'gurobi' => 'Gurobi (MILP)',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function routes(): HasMany
    {
        return $this->hasMany(RunRoute::class);
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['done', 'failed', 'cancelled'], true);
    }

    /** Finished with a usable set of routes (a stopped Gurobi run may still have its incumbent). */
    public function hasSolution(): bool
    {
        return $this->status === 'done'
            && ! in_array($this->solver_status, ['time_limit_no_solution', 'too_large', 'infeasible'], true)
            && ! ($this->solver_status === 'cancelled' && ($this->summary['routes'] ?? 0) === 0);
    }

    /** Token the solver API uses to find this run when asked to stop it. */
    public function runToken(): string
    {
        return 'run-'.$this->id;
    }

    /** Wall-clock seconds since the run started (null when not started). */
    public function elapsedSeconds(): ?float
    {
        if (! $this->started_at) {
            return null;
        }

        return round($this->started_at->diffInMilliseconds($this->finished_at ?? now()) / 1000, 1);
    }

    /** Short description of the method's stopping settings, for tables. */
    public function settingsLabel(): string
    {
        $o = $this->options ?? [];

        return match ($this->method) {
            'lns_sa' => 'α='.($o['cooling_rate'] ?? 0.9998).' · T_end/T₀='.($o['end_temp_ratio'] ?? 0.001),
            'gurobi' => 'gap ≤ '.round(($o['mip_gap'] ?? 0) * 100, 2).'%'.(! empty($o['force']) ? ' · forced' : ''),
            default => '—',
        };
    }
}
