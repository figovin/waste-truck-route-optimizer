@extends('layouts.app')
@section('title', $depot->name)
@section('content')
<div class="mb-5 flex flex-wrap items-start justify-between gap-3">
    <div>
        <a href="{{ route('depots.index') }}" class="text-sm">← All depots</a>
        <h1 class="mt-1">{{ $depot->name }}</h1>
        <p class="mt-1 text-sm text-muted">{{ $depot->kota }}@if ($depot->kecamatan) · District {{ $depot->kecamatan }}@endif
            @if ($depot->hasCoordinates()) · {{ round($depot->lat, 5) }}, {{ round($depot->lon, 5) }}
            @else · no coordinates @endif</p>
        @if ($depot->notes)
            @php
                [$addr, $src] = array_pad(explode("\nSumber: ", $depot->notes, 2), 2, null);
            @endphp
            <p class="mt-1 max-w-3xl text-sm">{{ $addr }}</p>
            @if ($src)<p class="mt-0.5 text-xs text-muted">Source:
                @foreach (array_values(array_filter(array_map('trim', explode(';', $src)))) as $i => $u)
                    {{ $i ? ' · ' : '' }}
                    @if (str_starts_with($u, 'http'))
                        <a href="{{ $u }}" target="_blank" rel="noopener">{{ parse_url($u, PHP_URL_HOST) }}</a>
                    @else
                        {{ $u }}
                    @endif
                @endforeach</p>@endif
        @endif
    </div>
    <div class="flex gap-2">
        <a class="btn no-underline" href="{{ route('depots.edit', $depot) }}">Edit</a>
        <form method="post" action="{{ route('depots.destroy', $depot) }}" data-confirm="Delete this depot? Its vehicles will be left without a depot.">@csrf @method('DELETE')<button class="btn btn-danger">Delete</button></form>
    </div>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="card lg:col-span-2">
        <div class="card-h">
            <h2>Vehicles at this depot <span class="badge badge-gray ml-1">{{ $vehicles->total() }}</span></h2>
            <div class="flex gap-2">
                <form method="get" class="flex gap-2"><input class="input w-44" name="q" value="{{ request('q') }}" placeholder="Search code / type…"></form>
                <a class="btn btn-primary btn-sm no-underline" href="{{ route('vehicles.create', ['depot_id' => $depot->id]) }}">+ New</a>
            </div>
        </div>
        <div class="overflow-x-auto"><table class="tbl">
            <thead><tr><th>Code</th><th>Type</th><th class="text-right">Capacity (t)</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($vehicles as $v)
                <tr>
                    <td><a class="font-medium" href="{{ route('vehicles.show', $v) }}">{{ $v->code }}</a></td>
                    <td>{{ $v->type }}</td><td class="text-right tabular-nums">{{ $v->capacity_ton }}</td>
                    <td>@if ($v->active)<span class="badge badge-green">active</span>@else<span class="badge badge-gray">inactive</span>@endif</td>
                    <td class="text-right"><form method="post" action="{{ route('depots.detach', [$depot, $v]) }}">@csrf @method('PATCH')<button class="text-xs text-red-700 hover:underline">detach</button></form></td>
                </tr>
            @empty <tr><td colspan="5" class="py-8 text-center text-muted">No vehicles at this depot yet.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 pb-4">@include('partials.pager', ['paginator' => $vehicles])</div>
    </section>

    <div class="space-y-6">
        @if ($depot->hasCoordinates())
            @php $mapPts = $nearbyTps->prepend(['kind' => 'depot', 'name' => $depot->name, 'lat' => $depot->lat, 'lon' => $depot->lon])->values(); @endphp
            <div class="map !h-64" data-map-points='@json($mapPts)'></div>
        @endif
        <section class="card">
            <div class="card-h"><h2>Fleet summary</h2></div>
            <table class="tbl"><tbody>
                @forelse ($byType as $t)<tr><td>{{ $t->type }}</td><td class="text-right tabular-nums">{{ $t->c }} units</td><td class="text-right tabular-nums text-muted">{{ $t->cap }} t</td></tr>
                @empty <tr><td class="text-muted">—</td></tr>@endforelse
            </tbody></table>
        </section>
        <section class="card">
            <div class="card-h"><h2>Move vehicles here</h2></div>
            <form method="post" action="{{ route('depots.attach', $depot) }}" class="card-b space-y-3">@csrf
                <textarea class="textarea" name="codes" rows="3" placeholder="Vehicle codes, separated by commas or lines&#10;e.g. DTB-JP-001, CB-JP-014"></textarea>
                <button class="btn">Move</button>
            </form>
        </section>
    </div>
</div>
@endsection
