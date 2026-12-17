<?php

namespace App\Services;

use App\Models\Run;
use App\Models\RunRoute;

/** Fetches and stores simplified road polylines for every route of a run (used by the "all routes" map). */
class RouteGeometry
{
    private const CHUNK = 200;

    public function __construct(private PythonApi $api) {}

    /** @return int number of routes that got a geometry */
    public function fill(Run $run, ?int $limit = null): int
    {
        $done = 0;
        $q = $run->routes()->whereNull('geometry')->orderBy('id');
        if ($limit) {
            $q->limit($limit);
        }
        $q->chunkById(self::CHUNK, function ($routes) use (&$done) {
            $paths = $this->api->geometryBatch($routes->map(fn (RunRoute $r) => $r->waypoints())->all());
            foreach ($routes->values() as $i => $r) {
                // fall back to the straight visiting order when OSRM cannot match a route
                $r->update(['geometry' => $paths[$i] ?? $r->waypoints()]);
                $done++;
            }
        });

        return $done;
    }

    /** Cache key set while the solver job is still fetching road geometry for a run. */
    public static function pendingKey(Run $run): string
    {
        return 'geometry-pending:'.$run->id;
    }
}
