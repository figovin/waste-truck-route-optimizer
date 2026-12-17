@extends('layouts.app')
@section('title', $vehicle->code)
@section('content')
<div class="mb-5 flex flex-wrap items-start justify-between gap-3">
    <div><a href="{{ route('vehicles.index') }}" class="text-sm">← All vehicles</a><h1 class="mt-1">{{ $vehicle->code }}</h1>
        <p class="mt-1 text-sm text-muted">{{ $vehicle->type }} · {{ $vehicle->capacity_ton }} t @if ($vehicle->active)<span class="badge badge-green ml-1">active</span>@else<span class="badge badge-gray ml-1">inactive</span>@endif</p></div>
    <div class="flex gap-2"><a class="btn no-underline" href="{{ route('vehicles.edit', $vehicle) }}">Edit</a>
        <form method="post" action="{{ route('vehicles.destroy', $vehicle) }}" data-confirm="Delete this vehicle?">@csrf @method('DELETE')<button class="btn btn-danger">Delete</button></form></div>
</div>
<div class="grid gap-6 lg:grid-cols-3">
    <section class="card lg:col-span-2"><div class="card-h"><h2>Details</h2></div>
        <dl class="grid gap-x-6 gap-y-4 p-5 text-sm sm:grid-cols-2">
            <div><dt class="label">Depot / Satpel</dt><dd>@if ($vehicle->depot)<a href="{{ route('depots.show', $vehicle->depot) }}">{{ $vehicle->depot->name }}</a>@else<span class="badge badge-red">no depot</span>@endif</dd></div>
            <div><dt class="label">Assigned city</dt><dd>{{ $vehicle->kota ?: '—' }}</dd></div>
            <div><dt class="label">Service area</dt><dd>{{ $vehicle->allowSummary() }}</dd></div>
            <div><dt class="label">End points</dt><dd>{{ $endpoints->pluck('name')->implode(', ') ?: '—' }} @if ($vehicle->endpoint_mode === 'default')<span class="text-muted">(all)</span>@endif</dd></div>
            <div class="sm:col-span-2"><dt class="label">Notes</dt><dd class="text-muted">{{ $vehicle->notes ?: '—' }}</dd></div>
        </dl></section>
    <section class="card"><div class="card-h"><h2>TPS reach</h2></div><div class="card-b">
        <div class="stat-n">{{ Number::format($reachTps, locale: 'en') }}</div><div class="stat-l">TPS it can serve</div>
        <div class="stat-n mt-3">{{ Number::format($reachTon, 1, locale: 'en') }}</div><div class="stat-l">t/day of waste within reach</div>
        @if ($reachTps === 0)<p class="alert alert-warn mt-3">The service area is empty, so this vehicle will not be used.</p>@endif
    </div></section>
</div>
@endsection
