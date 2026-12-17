<?php

namespace App\Http\Controllers;

use App\Models\Depot;
use App\Models\Tps;
use App\Models\Vehicle;
use App\Services\Importer;
use Illuminate\Http\Request;

class DepotController extends Controller
{
    private function rules(?Depot $d = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120', 'unique:depots,name'.($d ? ",{$d->id}" : '')],
            'kota' => ['required', 'string', 'max:80'],
            'kecamatan' => ['nullable', 'string', 'max:80'],
            'lat' => ['nullable', 'numeric', 'between:-6.45,-6.05', 'required_with:lon'],
            'lon' => ['nullable', 'numeric', 'between:106.65,107.10', 'required_with:lat'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function index(Request $r)
    {
        $depots = Depot::query()->withCount('vehicles')
            ->when($r->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('kecamatan', 'like', "%$s%")))
            ->when($r->kota, fn ($q, $k) => $q->where('kota', $k))
            ->orderBy('kota')->orderBy('name')->paginate(25)->withQueryString();

        return view('depots.index', [
            'depots' => $depots, 'kotas' => Depot::distinct()->orderBy('kota')->pluck('kota'),
            'mapPoints' => Depot::whereNotNull('lat')->get()->map(fn ($d) => ['kind' => 'depot', 'name' => $d->name, 'lat' => $d->lat, 'lon' => $d->lon]),
        ]);
    }

    public function create(Request $r)
    {
        return view('depots.form', ['depot' => new Depot(['kota' => $r->kota]), 'kotas' => $this->kotas()]);
    }

    public function store(Request $r)
    {
        $data = $r->validate($this->rules()) + ['coord_source' => 'manual'];
        $depot = Depot::create($data);

        return redirect()->route('depots.show', $depot)->with('ok', 'Depot added.');
    }

    public function show(Depot $depot, Request $r)
    {
        $vehicles = $depot->vehicles()
            ->when($r->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('code', 'like', "%$s%")->orWhere('type', 'like', "%$s%")))
            ->orderBy('type')->orderBy('code')->paginate(20)->withQueryString();
        $byType = $depot->vehicles()->selectRaw('type, count(*) c, sum(capacity_ton) cap')->groupBy('type')->get();

        return view('depots.show', [
            'depot' => $depot, 'vehicles' => $vehicles, 'byType' => $byType,
            'nearbyTps' => $depot->hasCoordinates() ? Tps::where('kecamatan', $depot->kecamatan)->get(['name', 'lat', 'lon'])
                ->map(fn ($t) => ['kind' => 'tps', 'name' => $t->name, 'lat' => $t->lat, 'lon' => $t->lon]) : collect(),
        ]);
    }

    public function edit(Depot $depot)
    {
        return view('depots.form', ['depot' => $depot, 'kotas' => $this->kotas()]);
    }

    public function update(Request $r, Depot $depot)
    {
        $data = $r->validate($this->rules($depot));
        $moved = (string) $depot->lat !== (string) ($data['lat'] ?? '') || (string) $depot->lon !== (string) ($data['lon'] ?? '');
        $depot->update($data + ($moved ? ['coord_source' => 'manual'] : []));

        return redirect()->route('depots.show', $depot)->with('ok', 'Depot updated.');
    }

    public function destroy(Depot $depot)
    {
        $n = $depot->vehicles()->count();
        $depot->delete(); // vehicles keep existing, depot_id becomes null

        return redirect()->route('depots.index')->with('ok', "Depot deleted. $n vehicles now have no depot.");
    }

    /** Add vehicles (by code) to this depot. */
    public function attach(Request $r, Depot $depot)
    {
        $r->validate(['codes' => ['required', 'string']]);
        $codes = collect(preg_split('/[\s,;]+/', $r->codes, -1, PREG_SPLIT_NO_EMPTY));
        $found = Vehicle::whereIn('code', $codes)->get();
        Vehicle::whereIn('id', $found->pluck('id'))->update(['depot_id' => $depot->id]);
        $missing = $codes->diff($found->pluck('code'));

        return back()->with($missing->isEmpty() ? 'ok' : 'warn',
            "{$found->count()} vehicles moved to {$depot->name}.".($missing->isEmpty() ? '' : ' Not found: '.$missing->implode(', ')));
    }

    public function detach(Depot $depot, Vehicle $vehicle)
    {
        abort_unless($vehicle->depot_id === $depot->id, 404);
        $vehicle->update(['depot_id' => null]);

        return back()->with('ok', "{$vehicle->code} detached from the depot.");
    }

    public function importForm()
    {
        return view('import', [
            'title' => 'Import depots (CSV)', 'action' => route('depots.import'), 'back' => route('depots.index'),
            'columns' => 'name, city. Optional: district, lat, lon, notes. Depots whose name already exists are skipped. Coordinates may be left empty and filled in later, but a depot without coordinates cannot start a route.',
            'example' => "name,city,district,lat,lon\nSatpel Example,Kota Adm. Jakarta Pusat,Menteng,-6.1960,106.8320\n",
            'types' => [],
        ]);
    }

    public function import(Request $r, Importer $importer)
    {
        $r->validate(['file' => ['required', 'file', 'mimes:csv,txt']]);

        return back()->with('report', $importer->depots($r->file('file')->getRealPath(), $r->boolean('strict')));
    }

    private function kotas(): array
    {
        return array_keys(config('fleet.satpel'));
    }
}
