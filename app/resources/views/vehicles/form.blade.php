@extends('layouts.app')
@section('title', $vehicle->exists ? 'Edit vehicle' : 'Add vehicle')
@section('content')
@php
    $selKota = old('kota_allow', $vehicle->regions->where('level', 'kota')->pluck('value')->all());
    $selKec = old('kecamatan_allow', $vehicle->regions->where('level', 'kecamatan')->pluck('value')->implode(', '));
    $selProv = old('provinsi_allow', $vehicle->regions->contains('level', 'provinsi'));
    $selTps = old('tps_allow', $vehicle->allowedTps->pluck('id')->implode(', '));
    $selEp = old('endpoint_allow', $vehicle->allowedEndpoints->pluck('id')->all());
    $rm = old('region_mode', $vehicle->region_mode ?: 'default');
    $em = old('endpoint_mode', $vehicle->endpoint_mode ?: 'default');
@endphp
<h1 class="mb-5">{{ $vehicle->exists ? 'Edit vehicle' : 'Add vehicle' }}</h1>
<form method="post" action="{{ $vehicle->exists ? route('vehicles.update', $vehicle) : route('vehicles.store') }}" class="grid gap-6 lg:grid-cols-2">
    @csrf @if ($vehicle->exists) @method('PUT') @endif
    <section class="card"><div class="card-h"><h2>Identity</h2></div><div class="card-b space-y-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="code">Vehicle code</label><input class="input" id="code" name="code" value="{{ old('code', $vehicle->code) }}" required></div>
            <div><label class="label" for="type">Type</label>
                <select class="select" id="type" name="type" data-caps='@json(collect($types)->map->capacity_ton)'>
                    @foreach ($types as $t => $spec)<option @selected(old('type', $vehicle->type) === $t)>{{ $t }}</option>@endforeach
                </select></div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="capacity_ton">Capacity (t)</label><input class="input" id="capacity_ton" name="capacity_ton" type="number" step="0.01" value="{{ old('capacity_ton', $vehicle->capacity_ton ?? collect($types)->first()['capacity_ton']) }}" required>
                <p class="hint">Weight capacity is the binding constraint in the model.</p></div>
            <div><label class="label" for="capacity_m3">Volume (m³, optional)</label><input class="input" id="capacity_m3" name="capacity_m3" type="number" step="0.01" value="{{ old('capacity_m3', $vehicle->capacity_m3) }}"></div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="depot_id">Home depot / Satpel</label>
                <select class="select" id="depot_id" name="depot_id"><option value="">— no depot —</option>
                    @foreach ($depots->groupBy('kota') as $k => $ds)<optgroup label="{{ $k }}">@foreach ($ds as $d)<option value="{{ $d->id }}" @selected(old('depot_id', $vehicle->depot_id) == $d->id)>{{ $d->name }}</option>@endforeach</optgroup>@endforeach
                </select></div>
            <div><label class="label" for="kota">Assigned city</label>
                <select class="select" id="kota" name="kota"><option value="">— same as depot —</option>@foreach ($kotas as $k)<option @selected(old('kota', $vehicle->kota) === $k)>{{ $k }}</option>@endforeach</select></div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="active" value="1" @checked(old('active', $vehicle->active ?? true))> In service</label>
        <div><label class="label" for="notes">Notes</label><textarea class="textarea" id="notes" name="notes" rows="2">{{ old('notes', $vehicle->notes) }}</textarea></div>
    </div></section>

    <div class="space-y-6">
        <section class="card"><div class="card-h"><h2>Service area</h2></div><div class="card-b space-y-4" data-toggle-group="region">
            <label class="flex gap-2 text-sm"><input type="radio" name="region_mode" value="default" @checked($rm === 'default')><span><strong>Default</strong>: every TPS in the assigned city. Matches the field rule that operations are bound to the city.</span></label>
            <label class="flex gap-2 text-sm"><input type="radio" name="region_mode" value="custom" @checked($rm === 'custom')><span><strong>Custom</strong>: set it yourself (narrower or wider).</span></label>
            <div data-show-when="region" data-value="custom" class="space-y-4 rounded-lg border border-line bg-slate-50 p-4">
                <div><span class="label">Cities</span>
                    @foreach ($kotas as $k)<label class="mr-4 inline-flex items-center gap-1.5 text-sm"><input type="checkbox" name="kota_allow[]" value="{{ $k }}" @checked(in_array($k, (array) $selKota))>{{ str_replace('Kota Adm. Jakarta ', '', $k) }}</label>@endforeach</div>
                <div><label class="label">Districts (narrowing)</label><input class="input" name="kecamatan_allow" list="kec-list" value="{{ $selKec }}" placeholder="Menteng, Senen">
                    <datalist id="kec-list">@foreach ($kecList as $k)<option value="{{ $k }}">@endforeach</datalist></div>
                <div><label class="label">Specific TPS (internal ID)</label><textarea class="textarea" name="tps_allow" rows="2" placeholder="12, 45, 301">{{ $selTps }}</textarea></div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="provinsi_allow" value="1" @checked($selProv)> All of DKI Jakarta</label>
                <p class="hint">Crossing a city boundary means cross-region assistance, which in the field happens only on the province's instruction.</p>
            </div>
        </div></section>

        <section class="card"><div class="card-h"><h2>Allowed end points</h2></div><div class="card-b space-y-3" data-toggle-group="endpoint">
            <label class="flex gap-2 text-sm"><input type="radio" name="endpoint_mode" value="default" @checked($em === 'default')><span><strong>All end points</strong> (default; new end points are included automatically)</span></label>
            <label class="flex gap-2 text-sm"><input type="radio" name="endpoint_mode" value="custom" @checked($em === 'custom')><span><strong>Choose</strong></span></label>
            <div data-show-when="endpoint" data-value="custom" class="flex flex-wrap gap-4 rounded-lg border border-line bg-slate-50 p-4">
                @foreach ($endpoints as $e)<label class="inline-flex items-center gap-1.5 text-sm"><input type="checkbox" name="endpoint_allow[]" value="{{ $e->id }}" @checked(in_array($e->id, (array) $selEp))>{{ $e->name }}</label>@endforeach
            </div>
        </div></section>
        <div class="flex gap-2"><button class="btn btn-primary">Save</button><a class="btn no-underline" href="{{ $vehicle->exists ? route('vehicles.show', $vehicle) : route('vehicles.index') }}">Cancel</a></div>
    </div>
</form>
<script>
    document.getElementById('type')?.addEventListener('change', (e) => {
        const caps = JSON.parse(e.target.dataset.caps); const c = document.getElementById('capacity_ton');
        if (caps[e.target.value] && (!c.value || confirm('Use this type\'s default capacity (' + caps[e.target.value] + ' t)?'))) c.value = caps[e.target.value];
    });
</script>
@endsection
