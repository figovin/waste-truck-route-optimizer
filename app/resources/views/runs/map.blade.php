@extends('layouts.app')
@section('title', 'Map of all routes')
@section('content')
@php
    $first = $runs->first();
    $cols = ['', 'lg:grid-cols-1', 'lg:grid-cols-2', 'xl:grid-cols-3'][min($runs->count(), 3)] ?? 'xl:grid-cols-3';
@endphp
<div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div>
        <a class="text-sm" href="{{ route('runs.batch', $batch) }}">← Comparison</a>
        <h1 class="mt-1">{{ $single ? 'Map of all routes: '.$single->methodLabel() : 'Map of all routes per method' }}</h1>
        <p class="mt-1 text-sm text-muted">Preset {{ $first->profile->name }} · {{ $first->created_at->translatedFormat('d M Y H:i') }}. Each line = one trip: depot → TPS → end point → <strong>back to the depot</strong>. Click a line for details.</p>
    </div>
    @if ($single)<a class="btn no-underline" href="{{ route('runs.batch.map', $batch) }}">Compare all methods</a>@endif
</div>

<section class="card mb-4" data-map-filters>
    <div class="card-b flex flex-wrap items-end gap-3">
        <div><label class="label" for="f-kota">City</label><select id="f-kota" class="select w-44" data-f="kota"><option value="">All</option>@foreach ($filters['kotas'] as $k)<option value="{{ $k }}">{{ str_replace('Kota Adm. ', '', $k) }}</option>@endforeach</select></div>
        <div><label class="label" for="f-depot">Depot</label><select id="f-depot" class="select w-52" data-f="depot"><option value="">All</option>@foreach ($filters['depots'] as $d)<option>{{ $d }}</option>@endforeach</select></div>
        <div><label class="label" for="f-veh">Vehicle</label><input id="f-veh" class="input w-40" data-f="vehicle" placeholder="e.g. TR-JS"></div>
        <div><label class="label" for="f-color">Color</label><select id="f-color" class="select w-44" data-f="color"><option value="kota">by city</option><option value="vehicle">by vehicle</option><option value="endpoint">by end point</option></select></div>
        <label class="flex items-center gap-1.5 pb-2 text-sm"><input type="checkbox" data-f="tps"> TPS</label>
        <label class="flex items-center gap-1.5 pb-2 text-sm"><input type="checkbox" data-f="depots" checked> Depots &amp; end points</label>
        <div class="ml-auto pb-2 text-xs text-muted" data-legend></div>
    </div>
</section>

<div class="grid gap-4 {{ $cols }}">
    @foreach ($runs as $r)
        <section class="card overflow-hidden">
            <div class="card-h"><div><h2>{{ $r->methodLabel() }}</h2>
                    <div class="text-xs text-muted">{{ $r->method === 'greedy' ? '' : $r->settingsLabel().' · ' }}compute time <strong class="tabular-nums" data-map-time="{{ $r->id }}">{{ $r->runtime_seconds !== null ? Number::format($r->runtime_seconds, 1, locale: 'en').' s' : '—' }}</strong></div></div>
                <span class="text-right text-xs text-muted" data-map-stats="{{ $r->id }}">{{ $r->status === 'done' ? 'loading…' : '' }}</span></div>
            <div class="relative h-[68vh] min-h-[420px] w-full">
                <div class="h-full w-full" data-routes-map="{{ route('runs.map-data', $r) }}" data-run="{{ $r->id }}" data-status-url="{{ route('runs.status', $r) }}"
                     data-state="{{ $r->hasSolution() ? 'done' : ($r->isFinished() ? 'empty' : 'pending') }}" data-itinerary="{{ route('routes.index', ['run' => $r->id]) }}"></div>
                <div class="pointer-events-none absolute inset-0 z-[500] flex items-center justify-center bg-white/60 text-sm" data-map-overlay="{{ $r->id }}" @if ($r->hasSolution()) hidden @endif>
                    <div class="pointer-events-auto rounded-lg border border-line bg-white px-4 py-3 text-center shadow">
                        @if ($r->isFinished())@include('partials.status', ['run' => $r])<div class="mt-1 text-muted">{{ $r->status === 'failed' ? \Illuminate\Support\Str::limit($r->error, 140) : 'No routes to show.' }}</div>
                        @else<div class="font-medium" data-map-wait="{{ $r->id }}">{{ $r->status === 'running' ? 'Running…' : 'Waiting in queue…' }}</div><div class="mt-1 text-xs text-muted">The map appears by itself when this method finishes.</div>@endif
                    </div></div>
            </div>
        </section>
    @endforeach
</div>
<p class="mt-3 text-xs text-muted">Methods run one at a time; maps of finished methods appear first while others (e.g. MILP) are still computing. The maps are synced: pan or zoom one and the others follow. Lines use simplified OSRM road geometry; a dashed line means the geometry is not available yet (straight visiting order).</p>
@endsection
