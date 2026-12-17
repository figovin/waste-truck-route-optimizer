<?php

namespace App\Http\Controllers;

use App\Models\Depot;
use App\Models\EndPoint;
use App\Models\Profile;
use App\Models\Run;
use App\Models\Tps;
use App\Models\Vehicle;
use App\Services\PythonApi;

class DashboardController extends Controller
{
    public function __invoke(PythonApi $api)
    {
        $health = $api->health();

        return view('dashboard', [
            'stats' => [
                'tps' => Tps::count(), 'demand' => Tps::sum('demand_ton'), 'depots' => Depot::count(),
                'vehicles' => Vehicle::count(), 'endpoints' => EndPoint::count(), 'profiles' => Profile::count(),
            ],
            'noCoords' => Depot::whereNull('lat')->orWhereNull('lon')->count(),
            'noDepot' => Vehicle::whereNull('depot_id')->count(),
            'health' => $health,
            'runs' => Run::with('profile')->latest()->limit(6)->get(),
        ]);
    }
}
