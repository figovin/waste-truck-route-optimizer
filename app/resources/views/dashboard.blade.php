@extends('layouts.app')
@section('title', 'Home')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1>Home</h1>
        <p class="mt-1 text-sm text-muted">Manage the data, set up scenarios, then compare the three methods on the same data.</p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('profiles.index') }}" class="btn no-underline">Scenario presets</a>
        <a href="{{ route('runs.create') }}" class="btn btn-primary no-underline">Optimize routes →</a>
    </div>
</div>

<div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6">
    @foreach ([['TPS', Number::format($stats['tps'], locale: 'en'), route('tps.index')], ['Waste (t/day)', Number::format($stats['demand'], 0, locale: 'en'), route('tps.index')],
        ['Depot / Satpel', $stats['depots'], route('depots.index')], ['Vehicles', Number::format($stats['vehicles'], locale: 'en'), route('vehicles.index')],
        ['End points', $stats['endpoints'], route('endpoints.index')], ['Preset', $stats['profiles'], route('profiles.index')]] as [$l, $n, $u])
        <a href="{{ $u }}" class="stat no-underline transition hover:border-brand-500"><div class="stat-n">{{ $n }}</div><div class="stat-l">{{ $l }}</div></a>
    @endforeach
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="card lg:col-span-2">
        <div class="card-h"><h2>Recent runs</h2><a href="{{ route('runs.index') }}" class="text-sm">All results →</a></div>
        @if ($runs->isEmpty())
            <div class="card-b text-sm text-muted">No runs yet. Start from <a href="{{ route('runs.create') }}">Optimize</a>. Try a small scope first (e.g. one district) so Gurobi can finish too.</div>
        @else
            <table class="tbl">
                <thead><tr><th>Method</th><th>Preset</th><th>Status</th><th class="text-right">Distance (km)</th><th class="text-right">Time (s)</th><th></th></tr></thead>
                <tbody>
                @foreach ($runs as $run)
                    <tr>
                        <td>{{ $run->methodLabel() }}</td><td>{{ $run->profile->name }}</td>
                        <td>@include('partials.status', ['run' => $run])</td>
                        <td class="text-right tabular-nums">{{ $run->distance_km !== null ? Number::format($run->distance_km, 1, locale: 'en') : '—' }}</td>
                        <td class="text-right tabular-nums">{{ $run->runtime_seconds !== null ? Number::format($run->runtime_seconds, 1, locale: 'en') : '—' }}</td>
                        <td class="text-right"><a href="{{ route('runs.batch', $run->batch) }}">Open</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="card">
        <div class="card-h"><h2>System status</h2></div>
        <div class="card-b space-y-2.5 text-sm">
            <div class="flex justify-between"><span>Solver API (Python)</span>@if ($health)<span class="badge badge-green">up</span>@else<span class="badge badge-red">down</span>@endif</div>
            <div class="flex justify-between"><span>OSRM (road distances)</span>@if ($health['osrm'] ?? false)<span class="badge badge-green">up</span>@else<span class="badge badge-red">down</span>@endif</div>
            <div class="flex justify-between"><span>Gurobi license</span>@if ($health['gurobi_license_file'] ?? false)<span class="badge badge-green">file present</span>@else<span class="badge badge-orange">limited mode</span>@endif</div>
            @unless ($health)<p class="hint">Run <code>composer dev</code> in the <code>app/</code> folder to start everything.</p>@endunless
        </div>
        <div class="border-t border-line px-5 py-4 text-sm">
            <h2 class="mb-2">Needs attention</h2>
            <ul class="space-y-1.5">
                @if ($noCoords) <li class="flex gap-2"><span class="badge badge-red">{{ $noCoords }}</span><span>depots without coordinates</span></li> @endif
                @if ($noDepot) <li class="flex gap-2"><span class="badge badge-red">{{ $noDepot }}</span><span>vehicles without a depot</span></li> @endif
                @if (! $noCoords && ! $noDepot) <li class="text-muted">Nothing.</li> @endif
            </ul>
        </div>
    </section>
</div>
@endsection
