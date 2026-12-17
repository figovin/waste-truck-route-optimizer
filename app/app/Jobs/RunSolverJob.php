<?php

namespace App\Jobs;

use App\Models\Run;
use App\Services\ProblemBuilder;
use App\Services\PythonApi;
use App\Services\RouteGeometry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RunSolverJob implements ShouldQueue
{
    use Queueable;

    /** Solvers have no time limit (they finish or are stopped by hand), so neither does the job. */
    public int $timeout = 0;

    public int $tries = 1;

    public function __construct(public int $runId) {}

    public function handle(ProblemBuilder $builder, PythonApi $api, RouteGeometry $geometry): void
    {
        $run = Run::with('profile.overrides')->findOrFail($this->runId);
        if ($run->status === 'cancelled') {
            return; // stopped while still queued
        }
        $run->update(['status' => 'running', 'started_at' => now(), 'error' => null]);

        try {
            $built = $builder->build($run->profile, $run->scope ?? []);
            if (! $built['problem']['tps'] || ! $built['problem']['vehicles']) {
                throw new \RuntimeException(implode(' ', $built['warnings']) ?: 'No data.');
            }
            $res = $api->solve($run->method, $built['problem'], ($run->options ?? []) + ['run_token' => $run->runToken()]);

            // set before the run turns "done", so the live map knows road geometry is still coming
            Cache::put(RouteGeometry::pendingKey($run), true, 3600);
            DB::transaction(function () use ($run, $res, $built) {
                $run->routes()->delete();
                foreach (array_chunk($res['routes'], 200) as $chunk) {
                    $run->routes()->insert(array_map(fn ($r) => [
                        'run_id' => $run->id, 'vehicle_id' => $r['vehicle_id'], 'vehicle_code' => $r['vehicle_code'],
                        'trip_no' => $r['trip_no'], 'depot_name' => $r['depot']['name'], 'endpoint_name' => $r['endpoint']['name'],
                        'distance_km' => $r['distance_km'], 'duration_min' => $r['duration_min'], 'load_ton' => $r['load_ton'],
                        'capacity_ton' => $r['capacity_ton'], 'stops_count' => count($r['stops']),
                        'stops' => json_encode($r['stops']), 'depot' => json_encode($r['depot']), 'endpoint' => json_encode($r['endpoint']),
                    ], $chunk));
                }
                $run->update([
                    'status' => 'done', 'finished_at' => now(), 'solver_status' => $res['status'],
                    'distance_km' => $res['distance_total'], 'runtime_seconds' => $res['runtime_seconds'],
                    'summary' => $res['summary'], 'meta' => $res['meta'] + ['warnings' => $built['warnings']],
                    'trace' => $res['trace'], 'unserved' => $res['unserved'],
                ]);
            });
        } catch (\Throwable $e) {
            Cache::forget(RouteGeometry::pendingKey($run));
            $run->update(['status' => 'failed', 'finished_at' => now(), 'error' => $e->getMessage()]);

            return;
        }

        // Road geometry for the "all routes" map. Not part of the solve: runtime_seconds is already
        // recorded, and a failure here only means the map falls back to straight lines.
        try {
            $geometry->fill($run);
        } catch (\Throwable $e) {
            report($e);
        } finally {
            Cache::forget(RouteGeometry::pendingKey($run));
        }
    }
}
