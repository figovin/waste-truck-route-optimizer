<?php

namespace App\Http\Controllers;

use App\Models\Tps;
use App\Services\Importer;
use Illuminate\Http\Request;

class TpsController extends Controller
{
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'lat' => ['required', 'numeric', 'between:-6.45,-6.05'],
            'lon' => ['required', 'numeric', 'between:106.65,107.10'],
            'demand_ton' => ['required', 'numeric', 'min:0', 'max:1000'],
            'kota' => ['required', 'string', 'max:80'],
            'kecamatan' => ['nullable', 'string', 'max:80'],
            'tipe' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function index(Request $r)
    {
        $tps = Tps::query()
            ->when($r->q, fn ($q, $s) => $q->where('name', 'like', "%$s%"))
            ->when($r->kota, fn ($q, $v) => $q->where('kota', $v))
            ->when($r->kecamatan, fn ($q, $v) => $q->where('kecamatan', $v))
            ->when($r->big, fn ($q) => $q->where('demand_ton', '>', 10))
            ->orderBy('kota')->orderBy('kecamatan')->orderBy('name')->paginate(25)->withQueryString();

        return view('tps.index', [
            'tps' => $tps, 'kotas' => Tps::distinct()->orderBy('kota')->pluck('kota'),
            'kecs' => Tps::when($r->kota, fn ($q, $v) => $q->where('kota', $v))->distinct()->orderBy('kecamatan')->pluck('kecamatan'),
            'total' => Tps::count(), 'tons' => Tps::sum('demand_ton'),
        ]);
    }

    public function create()
    {
        return view('tps.form', ['tps' => new Tps, 'kotas' => array_keys(config('fleet.satpel'))]);
    }

    public function store(Request $r)
    {
        $t = Tps::create($r->validate($this->rules()) + ['source' => 'manual']);

        return redirect()->route('tps.show', $t)->with('ok', 'TPS added.');
    }

    public function show(Tps $tps)
    {
        return view('tps.show', ['tps' => $tps]);
    }

    public function edit(Tps $tps)
    {
        return view('tps.form', ['tps' => $tps, 'kotas' => array_keys(config('fleet.satpel'))]);
    }

    public function update(Request $r, Tps $tps)
    {
        $tps->update($r->validate($this->rules()));

        return redirect()->route('tps.show', $tps)->with('ok', 'TPS updated.');
    }

    public function destroy(Tps $tps)
    {
        $tps->delete();

        return redirect()->route('tps.index')->with('ok', 'TPS deleted.');
    }

    public function importForm()
    {
        return view('import', [
            'title' => 'Import TPS (CSV)', 'action' => route('tps.import'), 'back' => route('tps.index'),
            'columns' => 'name, lat, lon, city, demand_ton (t/day). Optional: district, source_id, type, notes. The SILIKA export (Nama TPS, Latitude, Longitude, Wilayah Kota, Timbulan Sampah (ton/hari), …) is recognised as is.',
            'example' => "name,lon,lat,city,district,demand_ton\nTPS Example,106.8456,-6.2088,Kota Adm. Jakarta Pusat,Menteng,2.5\n",
            'types' => [],
        ]);
    }

    public function import(Request $r, Importer $importer)
    {
        $r->validate(['file' => ['required', 'file', 'mimes:csv,txt']]);

        return back()->with('report', $importer->tps($r->file('file')->getRealPath(), $r->boolean('strict'), 'csv'));
    }
}
