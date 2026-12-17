@extends('layouts.app')
@section('title', $tps->exists ? 'Edit TPS' : 'Add TPS')
@section('content')
<h1 class="mb-5">{{ $tps->exists ? 'Edit TPS' : 'Add TPS' }}</h1>
<form method="post" action="{{ $tps->exists ? route('tps.update', $tps) : route('tps.store') }}" class="grid gap-6 lg:grid-cols-2">
    @csrf @if ($tps->exists) @method('PUT') @endif
    <section class="card"><div class="card-b space-y-4">
        <div><label class="label" for="name">TPS name</label><input class="input" id="name" name="name" value="{{ old('name', $tps->name) }}" required></div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="kota">City</label><select class="select" id="kota" name="kota">@foreach ($kotas as $k)<option @selected(old('kota', $tps->kota) === $k)>{{ $k }}</option>@endforeach</select></div>
            <div><label class="label" for="kecamatan">District</label><input class="input" id="kecamatan" name="kecamatan" value="{{ old('kecamatan', $tps->kecamatan) }}"></div>
        </div>
        <div class="grid gap-4 sm:grid-cols-3">
            <div><label class="label" for="demand_ton">Waste (t/day)</label><input class="input" id="demand_ton" name="demand_ton" type="number" step="0.001" min="0" value="{{ old('demand_ton', $tps->demand_ton) }}" required></div>
            <div><label class="label" for="lat">Latitude</label><input class="input" id="lat" name="lat" value="{{ old('lat', $tps->lat) }}" required></div>
            <div><label class="label" for="lon">Longitude</label><input class="input" id="lon" name="lon" value="{{ old('lon', $tps->lon) }}" required></div>
        </div>
        <div><label class="label" for="tipe">TPS type</label><input class="input" id="tipe" name="tipe" value="{{ old('tipe', $tps->tipe) }}"></div>
        <div><label class="label" for="notes">Notes</label><textarea class="textarea" id="notes" name="notes" rows="2">{{ old('notes', $tps->notes) }}</textarea></div>
        <div class="flex gap-2"><button class="btn btn-primary">Save</button><a class="btn no-underline" href="{{ $tps->exists ? route('tps.show', $tps) : route('tps.index') }}">Cancel</a>
    </div></div></section>
    <div class="map lg:h-[480px]" data-map-picker data-lat-input="#lat" data-lon-input="#lon"></div>
</form>
@endsection
