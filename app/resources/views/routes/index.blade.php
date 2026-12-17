@extends('layouts.app')
@section('title', 'Itinerary')
@section('content')
<div class="mb-5"><h1>Vehicle itineraries</h1><p class="mt-1 text-sm text-muted">Each truck's routes for the day. Search by vehicle code, depot, end point or TPS name; click a row to see it on the map.</p></div>
@if (! $run)
    <div class="card card-b text-sm text-muted">No results yet. <a href="{{ route('runs.create') }}">Optimize routes</a> first.</div>
@else
<section class="card mb-6">
    <form method="get" class="card-h flex-wrap">
        <select name="run" class="select max-w-md" onchange="this.form.submit()">@foreach ($runs as $r)<option value="{{ $r->id }}" @selected($run->id === $r->id)>#{{ $r->id }} · {{ $r->methodLabel() }} · {{ $r->profile->name }} · {{ Number::format($r->distance_km, 0, locale: 'en') }} km</option>@endforeach</select>
        <input class="input max-w-xs" name="q" value="{{ request('q') }}" placeholder="Search truck, depot, TPS…"><button class="btn">Search</button>
        @if (request('vehicle'))<input type="hidden" name="vehicle" value="{{ request('vehicle') }}">@endif
        <a class="btn no-underline ml-auto" href="{{ route('runs.map', $run) }}">Map of all routes →</a>
    </form>
    @php $nVeh = $vehicles->sum(fn ($g) => $g->count()); @endphp
    <details class="border-t border-slate-200 px-5 py-3" @if (request('vehicle')) open @endif>
        <summary class="cursor-pointer text-sm font-medium">Vehicles used in this run <span class="text-muted font-normal">· {{ Number::format($nVeh, locale: 'en') }} vehicles in {{ $vehicles->count() }} depots</span></summary>
        <div class="mt-3 flex flex-wrap items-center gap-3">
            <input id="veh-filter" class="input max-w-xs" placeholder="Filter vehicle, type or depot…" autocomplete="off">
            @if (request('vehicle'))
                <span class="badge badge-green">Showing {{ request('vehicle') }}</span>
                <a class="text-sm" href="{{ request()->fullUrlWithQuery(['vehicle' => null, 'page' => null]) }}">Show all vehicles</a>
            @endif
        </div>
        <div id="veh-groups" class="mt-3 max-h-96 space-y-1 overflow-y-auto pr-1">
            @foreach ($vehicles as $depot => $list)
                <details class="veh-group rounded border border-slate-200 bg-white" data-depot="{{ strtolower($depot) }}" @if ($list->contains('vehicle_code', request('vehicle'))) open @endif>
                    <summary class="cursor-pointer px-3 py-2 text-sm">{{ $depot }} <span class="text-muted">· {{ $list->count() }} vehicles · {{ $list->sum('trips') }} trips</span></summary>
                    <div class="flex flex-wrap gap-2 px-3 pb-3">
                        @foreach ($list as $v)
                            <a href="{{ request()->fullUrlWithQuery(['vehicle' => $v->vehicle_code, 'page' => null]) }}" data-key="{{ strtolower($v->vehicle_code.' '.$v->type.' '.$depot) }}"
                               class="veh-item badge {{ request('vehicle') === $v->vehicle_code ? 'badge-green' : 'badge-gray' }} no-underline" title="{{ $v->type }} · {{ Number::format($v->km, 1, locale: 'en') }} km">
                                {{ $v->vehicle_code }} <span class="font-normal opacity-70">{{ $v->type }} · {{ $v->trips }} {{ Str::plural('trip', $v->trips) }}</span></a>
                        @endforeach
                    </div>
                </details>
            @endforeach
        </div>
    </details>
</section>
<script>
document.getElementById('veh-filter')?.addEventListener('input', e => {
    const q = e.target.value.trim().toLowerCase();
    document.querySelectorAll('#veh-groups .veh-group').forEach(g => {
        let shown = 0;
        g.querySelectorAll('.veh-item').forEach(a => { const ok = !q || a.dataset.key.includes(q); a.hidden = !ok; shown += ok; });
        g.hidden = shown === 0;
        g.open = q !== '' && shown > 0;
    });
});
</script>
<div class="grid gap-6 xl:grid-cols-5">
    <section class="card xl:col-span-3">
        <div class="card-h"><h2>{{ Number::format($routes->total(), locale: 'en') }} routes</h2><span class="text-xs text-muted">click a row → map</span></div>
        <div class="overflow-x-auto"><table class="tbl">
            <thead><tr><th>Vehicle</th><th>Trip</th><th>Depot → end point</th><th class="text-right">TPS</th><th class="text-right">Load</th><th class="text-right">Distance</th></tr></thead>
            <tbody>
            @foreach ($routes as $i => $r)
                @php $routeData = ['id' => $r->id, 'idx' => $r->trip_no + $i, 'depot' => $r->depot, 'endpoint' => $r->endpoint, 'stops' => $r->stops]; @endphp
                <tr class="cursor-pointer" data-route='@json($routeData)'>
                    <td class="font-medium">{{ $r->vehicle_code }}</td><td>{{ $r->trip_no }}</td>
                    <td>{{ $r->depot_name }} <span class="text-muted">→ {{ $r->endpoint_name }}</span>
                        <details class="mt-1 text-xs text-muted" onclick="event.stopPropagation()"><summary class="cursor-pointer">{{ $r->stops_count }} stops</summary>
                            <ol class="mt-1 list-decimal pl-5">@foreach ($r->stops as $s)<li>{{ $s['name'] }} <span class="tabular-nums">— {{ $s['demand_ton'] }} t</span>@if (($s['chunk'][1] ?? 1) > 1) <span class="badge badge-gray">chunk {{ $s['chunk'][0] }}/{{ $s['chunk'][1] }}</span>@endif</li>@endforeach</ol></details></td>
                    <td class="text-right tabular-nums">{{ $r->stops_count }}</td>
                    <td class="text-right tabular-nums">{{ $r->load_ton }}/{{ $r->capacity_ton }} t</td>
                    <td class="text-right tabular-nums">{{ Number::format($r->distance_km, 1, locale: 'en') }} km</td>
                </tr>
            @endforeach
            </tbody></table></div>
        <div class="px-4 pb-4">@include('partials.pager', ['paginator' => $routes])</div>
    </section>
    <div class="xl:col-span-2">
        <div class="sticky top-4 space-y-3">
            <div id="route-map" class="map !h-[560px]" data-geometry-url="{{ route('runs.geometry', [$run, '__ID__']) }}"></div>
            <div id="geometry-note" class="alert alert-warn hidden">Road geometry is unavailable (OSRM or the API is down). The dashed line is the visiting order, not the road path.</div>
            <p class="text-xs text-muted"><span class="font-medium text-brand-700">D</span> depot · <span class="font-medium text-accent-600">F</span> end point · numbers = TPS order.</p>
        </div>
    </div>
</div>
@endif
@endsection
