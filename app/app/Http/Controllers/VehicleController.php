<?php

namespace App\Http\Controllers;

use App\Models\Depot;
use App\Models\EndPoint;
use App\Models\Tps;
use App\Models\Vehicle;
use App\Services\FleetService;
use App\Services\Importer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class VehicleController extends Controller
{
    public function index(Request $r)
    {
        $vehicles = Vehicle::query()->with('depot')
            ->when($r->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('code', 'like', "%$s%")->orWhere('notes', 'like', "%$s%")))
            ->when($r->type, fn ($q, $v) => $q->where('type', $v))
            ->when($r->kota, fn ($q, $v) => $q->where('kota', $v))
            ->when($r->depot, fn ($q, $v) => $q->where('depot_id', $v))
            ->orderBy('kota')->orderBy('type')->orderBy('code')->paginate(25)->withQueryString();

        return view('vehicles.index', [
            'vehicles' => $vehicles, 'types' => array_keys(config('fleet.types')), 'kotas' => array_keys(config('fleet.satpel')),
            'depots' => Depot::orderBy('name')->get(['id', 'name']),
            'total' => Vehicle::count(),
        ]);
    }

    public function create(Request $r)
    {
        return view('vehicles.form', $this->formData(new Vehicle([
            'depot_id' => $r->depot_id, 'active' => true, 'region_mode' => 'default', 'endpoint_mode' => 'default',
            'kota' => $r->depot_id ? Depot::find($r->depot_id)?->kota : null,
        ])));
    }

    public function store(Request $r)
    {
        $v = Vehicle::create($this->data($r));
        $this->saveAllow($r, $v);

        return redirect()->route('vehicles.show', $v)->with('ok', 'Vehicle added.');
    }

    public function show(Vehicle $vehicle)
    {
        $vehicle->load('depot', 'regions', 'allowedEndpoints', 'allowedTps');
        $reach = $this->reachable($vehicle);

        return view('vehicles.show', [
            'vehicle' => $vehicle, 'reachTps' => (clone $reach)->count(), 'reachTon' => (clone $reach)->sum('demand_ton'),
            'endpoints' => $vehicle->endpoint_mode === 'default' ? EndPoint::all() : $vehicle->allowedEndpoints,
        ]);
    }

    public function edit(Vehicle $vehicle)
    {
        return view('vehicles.form', $this->formData($vehicle->load('regions', 'allowedEndpoints', 'allowedTps')));
    }

    public function update(Request $r, Vehicle $vehicle)
    {
        $vehicle->update($this->data($r, $vehicle));
        $this->saveAllow($r, $vehicle);

        return redirect()->route('vehicles.show', $vehicle)->with('ok', 'Vehicle updated.');
    }

    public function destroy(Vehicle $vehicle)
    {
        $vehicle->delete();

        return redirect()->route('vehicles.index')->with('ok', 'Vehicle deleted.');
    }

    public function importForm()
    {
        return view('import', [
            'title' => 'Import vehicles (CSV)', 'action' => route('vehicles.import'), 'back' => route('vehicles.index'),
            'columns' => 'code, type. Optional: capacity_ton, depot (Satpel name), city, active, notes.',
            'example' => "code,type,depot,notes\nARB-JP-900,Arm Roll Besar,Satpel Senen,example\n",
            'types' => array_keys(config('fleet.types')),
        ]);
    }

    public function import(Request $r, Importer $importer)
    {
        $r->validate(['file' => ['required', 'file', 'mimes:csv,txt']]);

        return back()->with('report', $importer->vehicles($r->file('file')->getRealPath(), $r->boolean('strict')));
    }

    /** Create any missing vehicles from the DLH per-wilayah counts, spread evenly over that wilayah's Satpel. */
    public function seedDlh(FleetService $fleet)
    {
        $n = $fleet->seedFleet();

        return back()->with('ok', "$n new vehicles created from the DLH data (existing ones skipped).");
    }

    private function data(Request $r, ?Vehicle $v = null): array
    {
        $d = $r->validate([
            'code' => ['required', 'string', 'max:60', Rule::unique('vehicles', 'code')->ignore($v?->id)],
            'type' => ['required', 'string', 'max:60'],
            'capacity_ton' => ['required', 'numeric', 'gt:0', 'max:100'],
            'capacity_m3' => ['nullable', 'numeric', 'gt:0'],
            'depot_id' => ['nullable', 'exists:depots,id'],
            'kota' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'region_mode' => ['required', 'in:default,custom'],
            'endpoint_mode' => ['required', 'in:default,custom'],
        ]);
        $d['active'] = $r->boolean('active');
        $d['kota'] = ($d['kota'] ?? null) ?: (! empty($d['depot_id']) ? Depot::find($d['depot_id'])?->kota : null);

        return $d;
    }

    private function saveAllow(Request $r, Vehicle $v): void
    {
        DB::transaction(function () use ($r, $v) {
            $v->regions()->delete();
            $v->allowedTps()->detach();
            $v->allowedEndpoints()->detach();
            if ($v->region_mode === 'custom') {
                foreach ((array) $r->input('kota_allow', []) as $k) {
                    $v->regions()->create(['level' => 'kota', 'value' => $k]);
                }
                foreach (preg_split('/[\n,;]+/', (string) $r->input('kecamatan_allow'), -1, PREG_SPLIT_NO_EMPTY) as $kec) {
                    $v->regions()->create(['level' => 'kecamatan', 'value' => trim($kec)]);
                }
                if ($r->boolean('provinsi_allow')) {
                    $v->regions()->create(['level' => 'provinsi', 'value' => '']);
                }
                $ids = collect(preg_split('/[\s,;]+/', (string) $r->input('tps_allow'), -1, PREG_SPLIT_NO_EMPTY))->map('intval');
                $v->allowedTps()->sync(Tps::whereIn('id', $ids)->pluck('id'));
            }
            if ($v->endpoint_mode === 'custom') {
                $v->allowedEndpoints()->sync((array) $r->input('endpoint_allow', []));
            }
        });
    }

    private function formData(Vehicle $v): array
    {
        return [
            'vehicle' => $v, 'types' => config('fleet.types'), 'kotas' => array_keys(config('fleet.satpel')),
            'depots' => Depot::orderBy('kota')->orderBy('name')->get(), 'endpoints' => EndPoint::all(),
            'kecList' => Tps::distinct()->orderBy('kecamatan')->pluck('kecamatan'),
        ];
    }

    /** TPS this vehicle may serve by default rules or its custom allowlist. */
    private function reachable(Vehicle $v)
    {
        if ($v->region_mode === 'default') {
            return Tps::where('kota', $v->kota);
        }
        $regions = $v->regions;
        if ($regions->contains('level', 'provinsi')) {
            return Tps::query();
        }
        $ids = $v->allowedTps->pluck('id');

        return Tps::where(fn ($q) => $q
            ->whereIn('kota', $regions->where('level', 'kota')->pluck('value'))
            ->orWhereIn('kecamatan', $regions->where('level', 'kecamatan')->pluck('value'))
            ->orWhereIn('id', $ids));
    }
}
