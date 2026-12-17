@extends('layouts.app')
@section('title', $depot->exists ? 'Edit depot' : 'Add depot')
@section('content')
<h1 class="mb-5">{{ $depot->exists ? 'Edit depot' : 'Add depot' }}</h1>
<form method="post" action="{{ $depot->exists ? route('depots.update', $depot) : route('depots.store') }}" class="grid gap-6 lg:grid-cols-2">
    @csrf @if ($depot->exists) @method('PUT') @endif
    <section class="card"><div class="card-b space-y-4">
        <div><label class="label" for="name">Depot / Satpel name</label><input class="input" id="name" name="name" value="{{ old('name', $depot->name) }}" required placeholder="Satpel Menteng"></div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="kota">City</label>
                <select class="select" id="kota" name="kota" required>@foreach ($kotas as $k)<option @selected(old('kota', $depot->kota) === $k)>{{ $k }}</option>@endforeach</select></div>
            <div><label class="label" for="kecamatan">District</label><input class="input" id="kecamatan" name="kecamatan" value="{{ old('kecamatan', $depot->kecamatan) }}"></div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="lat">Latitude</label><input class="input" id="lat" name="lat" value="{{ old('lat', $depot->lat) }}" inputmode="decimal" placeholder="-6.2000000"></div>
            <div><label class="label" for="lon">Longitude</label><input class="input" id="lon" name="lon" value="{{ old('lon', $depot->lon) }}" inputmode="decimal" placeholder="106.8300000"></div>
        </div>
        <p class="hint">Click the map to place the point, or type the coordinates. Supported area: Jakarta and around Bantargebang.</p>
        <div><label class="label" for="notes">Notes</label><textarea class="textarea" id="notes" name="notes" rows="2">{{ old('notes', $depot->notes) }}</textarea></div>
        <div class="flex gap-2"><button class="btn btn-primary">Save</button><a class="btn no-underline" href="{{ $depot->exists ? route('depots.show', $depot) : route('depots.index') }}">Cancel</a></div>
    </div></section>
    <div class="map lg:h-[520px]" data-map-picker data-lat-input="#lat" data-lon-input="#lon"></div>
</form>
@endsection
