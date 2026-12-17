<?php

namespace App\Http\Controllers;

use App\Jobs\RunSolverJob;
use App\Models\Depot;
use App\Models\Profile;
use App\Models\Run;
use App\Models\RunRoute;
use App\Models\Tps;
use App\Models\Vehicle;
use App\Services\PythonApi;
use App\Services\RouteGeometry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class RunController extends Controller
{
    public function index()
    {
        $batches = Run::query()->selectRaw('batch, max(id) as last_id, count(*) as n')->groupBy('batch')->orderByDesc('last_id')->paginate(12);
        $runs = Run::with('profile')->whereIn('batch', $batches->pluck('batch'))->orderBy('id')->get()->groupBy('batch');

        return view('runs.index', ['batches' => $batches, 'runs' => $runs]);
    }

    public function create(Request $r)
    {
        $scales = config('fleet.scale_presets');
        $scale = $scales[$r->query('scale')] ?? null;
        // shared defaults of every scale preset: all three methods, seed 1
        $pre = $scale ? $scale['values'] + ['mode' => 'all', 'methods' => ['greedy', 'lns_sa', 'gurobi'], 'seed' => 1,
            'cooling_rate' => 0.9998, 'end_temp_ratio' => 0.001, 'mip_gap' => 0] : [];

        return view('runs.create', [
            'scales' => $scales, 'scale' => $scale ? $r->query('scale') : null, 'pre' => $pre,
            'profiles' => Profile::orderByDesc('is_default')->orderBy('name')->get(), 'selected' => $r->profile,
            'kotas' => array_keys(config('fleet.satpel')), 'kecList' => Tps::distinct()->orderBy('kecamatan')->pluck('kecamatan'),
            'vehicles' => Vehicle::where('active', true)->orderBy('code')->get(['id', 'code', 'type', 'kota']),
            'depots' => Depot::orderBy('name')->get(['id', 'name']), 'methods' => Run::METHODS,
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'profile_id' => ['required', 'exists:profiles,id'],
            'methods' => ['required', 'array', 'min:1'], 'methods.*' => ['in:greedy,lns_sa,gurobi'],
            'mode' => ['required', 'in:all,vehicle,tps'],
            'kota' => ['nullable', 'array'], 'kecamatan' => ['nullable', 'array'],
            'max_tps' => ['nullable', 'integer', 'min:1', 'max:5000'], 'max_vehicles_per_depot' => ['nullable', 'integer', 'min:1', 'max:500'],
            'vehicle_fraction' => ['nullable', 'numeric', 'gt:0', 'max:1'],
            'vehicle_code' => ['nullable', 'string'], 'tps_ids' => ['nullable', 'string'],
            'seed' => ['required', 'integer'],
            'cooling_rate' => ['nullable', 'numeric', 'gt:0', 'lt:1'], 'end_temp_ratio' => ['nullable', 'numeric', 'gt:0', 'lt:1'],
            'gurobi_force' => ['nullable', 'boolean'],
            'mip_gap' => ['nullable', 'numeric', 'between:0,1'], 'threads' => ['nullable', 'integer', 'between:1,64'],
        ]);

        $scope = ['seed' => (int) $d['seed']];
        if ($d['mode'] === 'vehicle') {
            $v = Vehicle::where('code', trim((string) $r->vehicle_code))->first();
            if (! $v) {
                return back()->withInput()->withErrors(['vehicle_code' => 'Vehicle code not found.']);
            }
            $scope['vehicle_ids'] = [$v->id];
        } elseif ($d['mode'] === 'tps') {
            $ids = Tps::whereIn('id', preg_split('/[\s,;]+/', (string) $r->tps_ids, -1, PREG_SPLIT_NO_EMPTY))->pluck('id')->all();
            if (! $ids) {
                return back()->withInput()->withErrors(['tps_ids' => 'Enter at least one valid TPS ID.']);
            }
            $scope['tps_ids'] = $ids;
            $scope['max_vehicles'] = 40;
        } else {
            foreach (['kota', 'kecamatan'] as $k) {
                if (! empty($d[$k])) {
                    $scope[$k] = $d[$k];
                }
            }
            foreach (['max_tps', 'max_vehicles_per_depot'] as $k) {
                if (! empty($d[$k])) {
                    $scope[$k] = (int) $d[$k];
                }
            }
            if (! empty($d['vehicle_fraction']) && (float) $d['vehicle_fraction'] < 1) {
                $scope['vehicle_fraction'] = (float) $d['vehicle_fraction'];
            }
        }
        // No time limits: LNS-SA stops when its temperature reaches T_end, Gurobi when it is optimal
        // (or within mip_gap). Either can be stopped by hand and keeps its best solution.
        $options = ['seed' => (int) $d['seed']];
        $perMethod = [
            'greedy' => $options,
            'lns_sa' => $options + ['cooling_rate' => (float) ($d['cooling_rate'] ?? 0.9998), 'end_temp_ratio' => (float) ($d['end_temp_ratio'] ?? 0.001)],
            'gurobi' => $options + ['mip_gap' => (float) ($d['mip_gap'] ?? 0), 'force' => $r->boolean('gurobi_force')]
                + (! empty($d['threads']) ? ['threads' => (int) $d['threads']] : []),
        ];

        $batch = Str::lower(Str::random(8));
        foreach (['greedy', 'lns_sa', 'gurobi'] as $m) { // fixed order; queue runs them one at a time so timings are not contended
            if (in_array($m, $d['methods'], true)) {
                $run = Run::create(['batch' => $batch, 'profile_id' => $d['profile_id'], 'method' => $m, 'scope' => $scope, 'options' => $perMethod[$m]]);
                RunSolverJob::dispatch($run->id);
            }
        }

        return redirect()->route('runs.batch', $batch)->with('ok', 'Run queued. The methods run one at a time so their compute times can be compared.');
    }

    public function show(Run $run)
    {
        $run->load('profile');

        return view('runs.show', ['run' => $run, 'peers' => Run::where('batch', $run->batch)->orderBy('id')->get()]);
    }

    public function batch(string $batch)
    {
        $runs = Run::with('profile')->where('batch', $batch)->orderBy('id')->get();
        abort_if($runs->isEmpty(), 404);

        return view('runs.batch', ['batch' => $batch, 'runs' => $runs]);
    }

    /** All routes of one run on a single map. */
    public function map(Run $run)
    {
        $run->load('profile');

        return view('runs.map', ['runs' => collect([$run]), 'batch' => $run->batch, 'single' => $run, 'filters' => $this->mapFilters()]);
    }

    /** All routes of every method in a batch, side by side; unfinished runs fill in as they finish. */
    public function batchMap(string $batch)
    {
        $runs = Run::with('profile')->where('batch', $batch)->orderBy('id')->get();
        abort_if($runs->isEmpty(), 404);

        return view('runs.map', ['runs' => $runs, 'batch' => $batch, 'single' => null, 'filters' => $this->mapFilters()]);
    }

    /** Compact JSON for the map: one entry per route, geometry already simplified by OSRM. */
    public function mapData(Run $run)
    {
        abort_unless($run->status === 'done', 404);
        $kota = Depot::pluck('kota', 'id');
        $routes = $run->routes()->orderBy('vehicle_code')->orderBy('trip_no')->get()->map(fn (RunRoute $r) => [
            'id' => $r->id, 'v' => $r->vehicle_code, 't' => $r->trip_no,
            'd' => $r->depot['name'], 'k' => $kota[$r->depot['id']] ?? '', 'e' => $r->endpoint['name'],
            'km' => round($r->distance_km, 1), 'load' => round($r->load_ton, 2), 'cap' => $r->capacity_ton,
            'g' => $r->geometry ?? $r->waypoints(), 'road' => $r->geometry !== null,
            's' => array_map(fn ($x) => [$x['lat'], $x['lon'], $x['name'], $x['demand_ton']], $r->stops),
        ]);
        $depots = $run->routes()->get(['depot'])->pluck('depot')->unique('id')->values();
        $endpoints = $run->routes()->get(['endpoint'])->pluck('endpoint')->unique('id')->values();

        return response()->json([
            'run' => ['id' => $run->id, 'method' => $run->methodLabel(), 'km' => $run->distance_km,
                'runtime' => $run->runtime_seconds, 'solver_status' => $run->solver_status, 'gap' => $run->meta['mip_gap'] ?? null],
            'routes' => $routes, 'depots' => $depots, 'endpoints' => $endpoints,
            'missing_geometry' => $routes->where('road', false)->count(),
            'geometry_pending' => Cache::has(RouteGeometry::pendingKey($run)),
        ]);
    }

    private function mapFilters(): array
    {
        return ['kotas' => array_keys(config('fleet.satpel')), 'depots' => Depot::orderBy('name')->pluck('name')];
    }

    public function status(Run $run)
    {
        $elapsed = $run->elapsedSeconds();

        return response()->json([
            'finished' => $run->isFinished(),
            'status' => $run->status, 'solver_status' => $run->solver_status,
            'has_routes' => $run->status === 'done' && $run->routes()->exists(),
            'runtime_seconds' => $run->runtime_seconds, 'elapsed_seconds' => $elapsed,
            'distance_km' => $run->distance_km, 'error' => $run->error,
            'label' => match ($run->status) {
                'queued' => 'Waiting in queue…',
                'running' => 'Running… '.($elapsed !== null ? gmdate($elapsed >= 3600 ? 'H:i:s' : 'i:s', (int) $elapsed) : ''),
                'cancelled' => 'Cancelled before it started',
                default => $run->status,
            },
        ]);
    }

    /** Stop a queued run, or ask the solver to stop a running one (it then reports its best solution so far). */
    public function cancel(Run $run, PythonApi $api)
    {
        if ($run->status === 'queued') {
            $run->update(['status' => 'cancelled', 'finished_at' => now()]);

            return back()->with('ok', $run->methodLabel().' cancelled before it started.');
        }
        if ($run->status !== 'running') {
            return back()->with('warn', 'This run has already finished.');
        }
        try {
            $api->cancel($run->runToken());
        } catch (\Throwable $e) {
            return back()->with('error', 'Could not stop the run: '.$e->getMessage());
        }

        return back()->with('ok', 'Stop request sent to '.$run->methodLabel().'. The best solution so far will be kept.');
    }

    public function geometry(Run $run, RunRoute $route, PythonApi $api)
    {
        abort_unless($route->run_id === $run->id, 404);
        $pts = [[$route->depot['lat'], $route->depot['lon']]];
        foreach ($route->stops as $s) {
            $pts[] = [$s['lat'], $s['lon']];
        }
        $pts[] = [$route->endpoint['lat'], $route->endpoint['lon']];
        $pts[] = $pts[0];
        try {
            return response()->json(['path' => $api->geometry($pts)]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    public function destroy(Run $run)
    {
        $batch = $run->batch;
        $run->delete();

        return Run::where('batch', $batch)->exists() ? redirect()->route('runs.batch', $batch) : redirect()->route('runs.index');
    }
}
