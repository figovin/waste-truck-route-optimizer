@extends('layouts.app')
@section('title', $endpoint->exists ? 'Edit end point' : 'Add end point')
@section('content')
<h1 class="mb-5">{{ $endpoint->exists ? 'Edit end point' : 'Add end point' }}</h1>
<form method="post" action="{{ $endpoint->exists ? route('endpoints.update', $endpoint) : route('endpoints.store') }}" class="grid gap-6 lg:grid-cols-2">
    @csrf @if ($endpoint->exists) @method('PUT') @endif
    <section class="card"><div class="card-b space-y-4">
        <div><label class="label" for="name">Name</label><input class="input" id="name" name="name" value="{{ old('name', $endpoint->name) }}" required></div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="lat">Latitude</label><input class="input" id="lat" name="lat" value="{{ old('lat', $endpoint->lat) }}" required></div>
            <div><label class="label" for="lon">Longitude</label><input class="input" id="lon" name="lon" value="{{ old('lon', $endpoint->lon) }}" required></div>
        </div>
        <div><label class="label" for="notes">Notes</label><textarea class="textarea" id="notes" name="notes" rows="2">{{ old('notes', $endpoint->notes) }}</textarea></div>
        <div class="flex gap-2"><button class="btn btn-primary">Save</button><a class="btn no-underline" href="{{ route('endpoints.index') }}">Cancel</a></div>
    </div></section>
    <div class="map lg:h-[420px]" data-map-picker data-lat-input="#lat" data-lon-input="#lon"></div>
</form>
@endsection
