@extends('layouts.app')
@section('title', 'Depot / Satpel')
@section('content')
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div><h1>Depot / Satpel</h1><p class="mt-1 text-sm text-muted">Where the fleet is parked. Click a depot to see the vehicles based there.</p></div>
    <div class="flex gap-2"><a class="btn no-underline" href="{{ route('depots.import') }}">Import CSV</a><a href="{{ route('depots.create') }}" class="btn btn-primary no-underline">+ Add depot</a></div>
</div>

<div class="grid gap-6 lg:grid-cols-5">
    <section class="card lg:col-span-3">
        <form method="get" class="card-h flex-wrap">
            <input class="input max-w-xs" name="q" value="{{ request('q') }}" placeholder="Search name / district…">
            <select name="kota" class="select max-w-[14rem]" onchange="this.form.submit()">
                <option value="">All cities</option>
                @foreach ($kotas as $k)<option @selected(request('kota') === $k)>{{ $k }}</option>@endforeach
            </select>
            <button class="btn">Search</button>
        </form>
        <div class="overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>Depot</th><th>City</th><th class="text-right">Vehicles</th><th>Coordinates</th></tr></thead>
            <tbody>
            @forelse ($depots as $d)
                <tr>
                    <td><a class="font-medium" href="{{ route('depots.show', $d) }}">{{ $d->name }}</a></td>
                    <td class="text-muted">{{ str_replace('Kota Adm. ', '', $d->kota) }}</td>
                    <td class="text-right tabular-nums">{{ $d->vehicles_count }}</td>
                    <td class="tabular-nums text-muted">{{ $d->hasCoordinates() ? round($d->lat, 5).', '.round($d->lon, 5) : '—' }}</td>
                </tr>
            @empty <tr><td colspan="4" class="py-8 text-center text-muted">No depots.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        <div class="px-4 pb-4">@include('partials.pager', ['paginator' => $depots])</div>
    </section>

    <div class="lg:col-span-2">
        <div class="map" data-map-points='@json($mapPoints)'></div>
    </div>
</div>
@endsection
