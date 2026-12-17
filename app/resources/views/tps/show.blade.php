@extends('layouts.app')
@section('title', $tps->name)
@section('content')
<div class="mb-5 flex flex-wrap items-start justify-between gap-3">
    <div><a href="{{ route('tps.index') }}" class="text-sm">← All TPS</a><h1 class="mt-1">{{ $tps->name }}</h1><p class="mt-1 text-sm text-muted">Internal ID {{ $tps->id }} @if ($tps->source_id !== null) · ID SILIKA {{ $tps->source_id }} @endif · source: {{ $tps->source }}</p></div>
    <div class="flex gap-2"><a class="btn no-underline" href="{{ route('tps.edit', $tps) }}">Edit</a>
        <form method="post" action="{{ route('tps.destroy', $tps) }}" data-confirm="Delete this TPS?">@csrf @method('DELETE')<button class="btn btn-danger">Delete</button></form></div>
</div>
<div class="grid gap-6 lg:grid-cols-2">
    <section class="card"><dl class="grid gap-4 p-5 text-sm sm:grid-cols-2">
        <div><dt class="label">Waste</dt><dd class="text-lg font-semibold text-navy-800">{{ Number::format($tps->demand_ton, 2, locale: 'en') }} t/day</dd></div>
        <div><dt class="label">Location</dt><dd>{{ $tps->kecamatan }}, {{ $tps->kota }}</dd></div>
        <div><dt class="label">Coordinates</dt><dd>{{ $tps->lat }}, {{ $tps->lon }}</dd></div>
        <div><dt class="label">Type / truck used in the field</dt><dd>{{ $tps->tipe ?: '—' }} / {{ $tps->jenis_truk ?: '—' }}</dd></div>
        @if ($tps->is_transit)<div class="sm:col-span-2"><span class="badge badge-gray">transit</span></div>@endif
        @if ($tps->demand_ton > 10)<div class="sm:col-span-2 alert alert-warn">Waste exceeds the biggest truck (10 t), so the model splits this TPS into several pickups.</div>@endif
        <div class="sm:col-span-2"><dt class="label">Notes</dt><dd class="text-muted">{{ $tps->notes ?: '—' }}</dd></div>
    </dl></section>
    @php $mapPts = [['kind' => 'tps', 'name' => $tps->name, 'lat' => $tps->lat, 'lon' => $tps->lon]]; @endphp
    <div class="map !h-72" data-map-points='@json($mapPts)'></div>
</div>
@endsection
