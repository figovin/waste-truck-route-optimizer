<?php

namespace App\Http\Controllers;

use App\Models\EndPoint;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EndPointController extends Controller
{
    private function rules(?EndPoint $e = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('end_points', 'name')->ignore($e?->id)],
            'lat' => ['required', 'numeric', 'between:-6.45,-6.05'],
            'lon' => ['required', 'numeric', 'between:106.65,107.10'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function index()
    {
        $eps = EndPoint::orderBy('name')->get();

        return view('endpoints.index', [
            'endpoints' => $eps,
            'mapPoints' => $eps->map(fn ($e) => ['kind' => 'endpoint', 'name' => $e->name, 'lat' => $e->lat, 'lon' => $e->lon]),
        ]);
    }

    public function create()
    {
        return view('endpoints.form', ['endpoint' => new EndPoint]);
    }

    public function store(Request $r)
    {
        EndPoint::create($r->validate($this->rules()));

        return redirect()->route('endpoints.index')->with('ok', 'End point added.');
    }

    public function edit(EndPoint $endpoint)
    {
        return view('endpoints.form', ['endpoint' => $endpoint]);
    }

    public function update(Request $r, EndPoint $endpoint)
    {
        $endpoint->update($r->validate($this->rules($endpoint)));

        return redirect()->route('endpoints.index')->with('ok', 'End point updated.');
    }

    public function destroy(EndPoint $endpoint)
    {
        if (EndPoint::count() <= 1) {
            return back()->with('warn', 'At least one end point is required.');
        }
        $endpoint->delete();

        return redirect()->route('endpoints.index')->with('ok', 'End point deleted.');
    }
}
