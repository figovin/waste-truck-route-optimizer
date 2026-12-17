<?php

namespace App\Http\Controllers;

use App\Models\Run;
use Illuminate\Http\Request;

/** The "view routes" tab: each truck's itinerary for a finished run, searchable and paginated. */
class RouteController extends Controller
{
    public function index(Request $r)
    {
        $runs = Run::with('profile')->where('status', 'done')->latest()->limit(40)->get();
        $run = $r->run ? Run::with('profile')->find($r->run) : $runs->first();
        $routes = $vehicles = null;
        if ($run) {
            $routes = $run->routes()
                ->when($r->vehicle, fn ($q, $v) => $q->where('vehicle_code', $v))
                ->when($r->q, function ($q, $s) {
                    $q->where(fn ($w) => $w->where('vehicle_code', 'like', "%$s%")->orWhere('depot_name', 'like', "%$s%")
                        ->orWhere('endpoint_name', 'like', "%$s%")->orWhere('stops', 'like', "%$s%"));
                })->orderBy('vehicle_code')->orderBy('trip_no')->paginate(20)->withQueryString();

            // vehicles used in this run, grouped by depot, for the accordion
            $vehicles = $run->routes()->leftJoin('vehicles', 'vehicles.id', '=', 'run_routes.vehicle_id')
                ->selectRaw('run_routes.depot_name, run_routes.vehicle_code, vehicles.type, COUNT(*) AS trips, SUM(run_routes.distance_km) AS km')
                ->groupBy('run_routes.depot_name', 'run_routes.vehicle_code', 'vehicles.type')
                ->orderBy('run_routes.depot_name')->orderBy('run_routes.vehicle_code')
                ->get()->groupBy('depot_name');
        }

        return view('routes.index', ['runs' => $runs, 'run' => $run, 'routes' => $routes, 'vehicles' => $vehicles]);
    }
}
