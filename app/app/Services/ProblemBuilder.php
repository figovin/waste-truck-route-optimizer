<?php

namespace App\Services;

use App\Models\Depot;
use App\Models\EndPoint;
use App\Models\Profile;
use App\Models\Tps;
use App\Models\Vehicle;
use App\Models\VehicleAllowRegion;
use Illuminate\Support\Facades\DB;

/**
 * Resolves base data + a profile's overrides + a run scope into the JSON snapshot the
 * Python solvers consume. This is the only place profile semantics live.
 *
 * Scope keys (all optional): kota[], kecamatan[], tps_ids[], vehicle_ids[], depot_ids[],
 * max_tps, max_vehicles_per_depot, vehicle_fraction, max_vehicles, seed.
 */
class ProblemBuilder
{
    /** @return array{problem: array, warnings: string[]} */
    public function build(Profile $profile, array $scope = []): array
    {
        $warnings = [];
        $ov = ['vehicle' => [], 'tps' => []];
        foreach ($profile->overrides as $o) {
            $ov[$o->entity][$o->entity_id][$o->attribute] = $o->value;
        }
        $seed = (int) ($scope['seed'] ?? 1);

        // ---- vehicles (before TPS: a single-vehicle scope narrows the TPS set)
        $vq = Vehicle::query()->where('active', true)->orderBy('id');
        if (! empty($scope['vehicle_ids'])) {
            $vq->whereIn('id', $scope['vehicle_ids']);
        }
        if (! empty($scope['kota']) && empty($scope['vehicle_ids']) && empty($scope['tps_ids'])) {
            $vq->whereIn('kota', $scope['kota']);
        }
        $vehicles = $vq->get()->filter(fn ($v) => ($ov['vehicle'][$v->id]['active'] ?? true) !== false)->values();
        $ids = $vehicles->pluck('id')->all();
        $regions = VehicleAllowRegion::whereIn('vehicle_id', $ids)->get()->groupBy('vehicle_id');
        $allowTps = DB::table('vehicle_allow_tps')->whereIn('vehicle_id', $ids)->get()->groupBy('vehicle_id');
        $allowEp = DB::table('vehicle_allow_endpoints')->whereIn('vehicle_id', $ids)->get()->groupBy('vehicle_id');
        $allEndpoints = EndPoint::pluck('id')->all();
        $depots = Depot::all()->keyBy('id');

        $rules = [];
        foreach ($vehicles as $v) {
            $o = $ov['vehicle'][$v->id] ?? [];
            if (isset($o['allow'])) {
                $reg = $o['allow']['regions'] ?? [];
                $tids = $o['allow']['tps_ids'] ?? [];
            } elseif ($v->region_mode === 'default') {
                $reg = $v->kota ? [['level' => 'kota', 'value' => $v->kota]] : [];
                $tids = [];
            } else {
                $reg = ($regions[$v->id] ?? collect())->map(fn ($r) => ['level' => $r->level, 'value' => $r->value])->all();
                $tids = ($allowTps[$v->id] ?? collect())->pluck('tps_id')->all();
            }
            $eps = $o['endpoint_ids'] ?? ($v->endpoint_mode === 'default' ? $allEndpoints
                : ($allowEp[$v->id] ?? collect())->pluck('end_point_id')->all());
            $depotId = $o['depot_id'] ?? $v->depot_id;
            $rules[$v->id] = [
                'id' => $v->id, 'code' => $v->code, 'type' => $v->type,
                'capacity_ton' => (float) ($o['capacity_ton'] ?? $v->capacity_ton),
                'depot_id' => $depotId, 'regions' => array_values($reg),
                'tps_ids' => array_map('intval', $tids), 'endpoint_ids' => array_map('intval', $eps),
            ];
        }
        // vehicles whose depot is missing or has no coordinates cannot start a route
        $noDepot = [];
        $rules = array_filter($rules, function ($r) use ($depots, &$noDepot) {
            $d = $depots[$r['depot_id']] ?? null;
            if (! $d || ! $d->hasCoordinates()) {
                $noDepot[] = $r['code'];

                return false;
            }

            return true;
        });
        if ($noDepot) {
            $warnings[] = count($noDepot).' vehicles skipped because their depot is missing or has no coordinates.';
        }
        if (! empty($scope['max_vehicles_per_depot'])) {
            $count = [];
            $rules = array_filter($rules, function ($r) use (&$count, $scope) {
                $count[$r['depot_id']] = ($count[$r['depot_id']] ?? 0) + 1;

                return $count[$r['depot_id']] <= (int) $scope['max_vehicles_per_depot'];
            });
        }
        // keep the same share of every depot's fleet (first ceil(f * n) by id), so a sampled scale keeps the city's truck/demand ratio
        if (! empty($scope['vehicle_fraction']) && (float) $scope['vehicle_fraction'] < 1) {
            $f = (float) $scope['vehicle_fraction'];
            $total = array_count_values(array_column($rules, 'depot_id'));
            $count = [];
            $rules = array_filter($rules, function ($r) use (&$count, $total, $f) {
                $count[$r['depot_id']] = ($count[$r['depot_id']] ?? 0) + 1;

                return $count[$r['depot_id']] <= (int) ceil($f * $total[$r['depot_id']]);
            });
        }

        // ---- TPS
        $tq = Tps::query()->orderBy('id');
        if (! empty($scope['tps_ids'])) {
            $tq->whereIn('id', $scope['tps_ids']);
        } else {
            if (! empty($scope['kota'])) {
                $tq->whereIn('kota', $scope['kota']);
            }
            if (! empty($scope['kecamatan'])) {
                $tq->whereIn('kecamatan', $scope['kecamatan']);
            }
        }
        $tps = $tq->get()->filter(fn ($t) => ($ov['tps'][$t->id]['active'] ?? true) !== false)->values();
        if (! empty($scope['vehicle_ids']) && empty($scope['tps_ids']) && empty($scope['kota']) && empty($scope['kecamatan'])) {
            $tps = $tps->filter(fn ($t) => collect($rules)->contains(fn ($r) => $this->allows($r, $t)))->values();
        }
        if (! empty($scope['max_tps']) && $tps->count() > (int) $scope['max_tps']) {
            $arr = $tps->all();
            mt_srand($seed);
            for ($i = count($arr) - 1; $i > 0; $i--) {
                $j = mt_rand(0, $i);
                [$arr[$i], $arr[$j]] = [$arr[$j], $arr[$i]];
            }
            $tps = collect(array_slice($arr, 0, (int) $scope['max_tps']));
            $warnings[] = 'Random sample of '.$scope['max_tps'].' TPS (seed '.$seed.').';
        }

        // ad-hoc TPS pickup: keep only the nearest capable vehicles so the payload stays small
        if (! empty($scope['tps_ids']) && empty($scope['vehicle_ids'])) {
            $first = $tps->first();
            $cap = (int) ($scope['max_vehicles'] ?? 40);
            $rules = collect($rules)->filter(fn ($r) => $tps->contains(fn ($t) => $this->allows($r, $t)))
                ->sortBy(fn ($r) => $first ? $this->hav($first->lat, $first->lon, $depots[$r['depot_id']]->lat, $depots[$r['depot_id']]->lon) : 0)
                ->take($cap)->all();
        }

        $usedDepots = collect($rules)->pluck('depot_id')->unique();
        $problem = [
            'depots' => $usedDepots->map(fn ($id) => [
                'id' => $id, 'name' => $depots[$id]->name, 'lat' => $depots[$id]->lat, 'lon' => $depots[$id]->lon,
                'kota' => $depots[$id]->kota, 'kecamatan' => (string) $depots[$id]->kecamatan,
            ])->values()->all(),
            'endpoints' => EndPoint::all()->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'lat' => $e->lat, 'lon' => $e->lon])->all(),
            'tps' => $tps->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'lat' => $t->lat, 'lon' => $t->lon,
                'demand_ton' => (float) ($ov['tps'][$t->id]['demand_ton'] ?? $t->demand_ton),
                'kota' => $t->kota, 'kecamatan' => (string) $t->kecamatan,
            ])->values()->all(),
            'vehicles' => array_values($rules),
            'settings' => [
                'trips_per_vehicle' => (int) $profile->setting('trips_per_vehicle'),
                'split_demand' => (bool) $profile->setting('split_demand'),
                'split_chunk_ton' => (float) $profile->setting('split_chunk_ton'),
                'split_auto' => (bool) $profile->setting('split_auto'),
                'distance_source' => 'osrm',
            ],
        ];
        if (! $problem['tps']) {
            $warnings[] = 'No TPS match the chosen scope.';
        }
        if (! $problem['vehicles']) {
            $warnings[] = 'No usable vehicles (active, with a depot that has coordinates).';
        }

        return ['problem' => $problem, 'warnings' => $warnings];
    }

    /** PHP mirror of the Python a_ik rule; only used to narrow scope, never for solving. */
    private function allows(array $rule, Tps $t): bool
    {
        if (in_array($t->id, $rule['tps_ids'], true)) {
            return true;
        }
        foreach ($rule['regions'] as $r) {
            if ($r['level'] === 'provinsi'
                || ($r['level'] === 'kota' && $r['value'] === $t->kota)
                || ($r['level'] === 'kecamatan' && $r['value'] === $t->kecamatan)) {
                return true;
            }
        }

        return false;
    }

    private function hav(float $la1, float $lo1, float $la2, float $lo2): float
    {
        $a = sin(deg2rad($la2 - $la1) / 2) ** 2 + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin(deg2rad($lo2 - $lo1) / 2) ** 2;

        return 12742 * asin(sqrt($a));
    }
}
