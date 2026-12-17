@extends('layouts.app')
@section('title', $profile->name)
@section('content')
@php $s = fn ($k) => $profile->setting($k); @endphp
<div class="mb-5 flex flex-wrap items-start justify-between gap-3">
    <div><a href="{{ route('profiles.index') }}" class="text-sm">← All presets</a><h1 class="mt-1">{{ $profile->name }} @if ($profile->is_default)<span class="badge badge-green align-middle">base</span>@endif</h1>
        <p class="mt-1 text-sm text-muted">@if ($profile->parent)Derived from <a href="{{ route('profiles.show', $profile->parent) }}">{{ $profile->parent->name }}</a> · @endif{{ $profile->overrides()->count() }} overrides</p></div>
    <div class="flex gap-2">
        <form method="post" action="{{ route('profiles.duplicate', $profile) }}">@csrf<button class="btn">Duplicate</button></form>
        @unless ($profile->is_default)<form method="post" action="{{ route('profiles.destroy', $profile) }}" data-confirm="Delete this preset and its runs?">@csrf @method('DELETE')<button class="btn btn-danger">Delete</button></form>@endunless
        <a class="btn btn-primary no-underline" href="{{ route('runs.create', ['profile' => $profile->id]) }}">Optimize →</a>
    </div>
</div>

<div class="grid gap-6 lg:grid-cols-3">
<div class="space-y-6 lg:col-span-2">
    <section class="card"><div class="card-h"><h2>Model settings</h2></div>
        <form method="post" action="{{ route('profiles.update', $profile) }}" class="card-b space-y-5">@csrf @method('PUT')
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label">Name</label><input class="input" name="name" value="{{ old('name', $profile->name) }}" required></div>
                <div><label class="label">Description</label><input class="input" name="description" value="{{ old('description', $profile->description) }}"></div>
            </div>
            <fieldset class="rounded-lg border border-line p-4"><legend class="px-1 text-sm font-semibold text-navy-800">Trips &amp; large TPS</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="label">Trips per vehicle / day</label><input class="input" type="number" name="trips_per_vehicle" min="1" max="10" value="{{ old('trips_per_vehicle', $s('trips_per_vehicle')) }}">
                        <p class="hint">One trip = depot → TPS… → end point → depot.</p></div>
                    <div><label class="label">Large-TPS chunk size (t)</label><input class="input" type="number" step="0.1" name="split_chunk_ton" value="{{ old('split_chunk_ton', $s('split_chunk_ton')) }}">
                        <p class="hint"><strong>Not</strong> a truck load limit. A TPS with more waste than this is split into several pickups. Trucks are still filled to capacity: a 10 t tronton can take two 5 t chunks in one trip.</p></div>
                </div>
                <label class="mt-3 flex items-start gap-2 text-sm"><input class="mt-1" type="checkbox" name="split_demand" value="1" @checked(old('split_demand', $s('split_demand')))><span><strong>Split large TPS</strong> into several pickups. Without this, a TPS with more waste than any truck counts as unserved.</span></label>
                <label class="mt-2 flex items-start gap-2 text-sm"><input class="mt-1" type="checkbox" name="split_auto" value="1" @checked(old('split_auto', $s('split_auto')))><span><strong>Fit to the fleet</strong>: cap chunks at the median capacity of the vehicles allowed to serve that TPS, so it does not depend on a few big trucks.</span></label>
            </fieldset>
            <button class="btn btn-primary">Save settings</button>
        </form></section>

    <section class="card"><div class="card-h"><h2>Active overrides</h2>
            @if ($groups->isNotEmpty())<form method="post" action="{{ route('profiles.overrides.clear', $profile) }}" data-confirm="Delete ALL overrides of this preset?">@csrf @method('DELETE')<button class="btn btn-danger btn-sm">Delete all</button></form>@endif</div>
        @if ($groups->isEmpty()) <div class="card-b text-sm text-muted">None yet. This preset equals the base data (apart from the model settings above).</div>
        @else
        @php $attrLabel = \App\Http\Controllers\ProfileController::attributeLabels(); @endphp
        <div class="flex flex-wrap gap-2 border-b border-line px-5 py-3">
            @foreach ($groups as $g)
                <span class="inline-flex items-center gap-1.5 rounded-full border border-line bg-slate-50 py-0.5 pl-3 pr-1 text-xs">
                    {{ $g->entity === 'vehicle' ? 'Vehicle' : 'TPS' }} · {{ $attrLabel[$g->attribute] ?? $g->attribute }} <strong class="tabular-nums">{{ $g->n }}</strong>
                    <form method="post" action="{{ route('profiles.overrides.clear', $profile) }}" data-confirm="Delete this group?">@csrf @method('DELETE')<input type="hidden" name="entity" value="{{ $g->entity }}"><input type="hidden" name="attribute" value="{{ $g->attribute }}"><button class="grid h-5 w-5 place-items-center rounded-full text-red-700 hover:bg-red-100" title="Delete group">×</button></form>
                </span>
            @endforeach
        </div>
        <form method="get" class="flex gap-2 px-5 pt-3"><input class="input max-w-xs" name="ov_q" value="{{ request('ov_q') }}" placeholder="Search vehicle code / TPS name…"><button class="btn btn-sm">Search</button></form>
        <div class="overflow-x-auto"><table class="tbl mt-2">
            <thead><tr><th>Item</th><th>Attribute</th><th>New value</th><th></th></tr></thead>
            <tbody>
            @foreach ($sample as $o)
                @php
                    $val = match ($o->attribute) {
                        'depot_id' => $names['depot'][$o->value] ?? '#'.$o->value,
                        'active' => $o->value ? 'active' : 'inactive',
                        'endpoint_ids' => collect($o->value)->map(fn ($id) => $names['endpoint'][$id] ?? '#'.$id)->implode(', '),
                        'allow' => collect($o->value['regions'] ?? [])->map(fn ($x) => $x['level'] === 'provinsi' ? 'All of DKI' : str_replace('Kota Adm. ', '', $x['value']))->implode(', '),
                        'capacity_ton', 'demand_ton' => $o->value.' t',
                        default => json_encode($o->value),
                    };
                @endphp
                <tr><td>@if ($o->entity === 'vehicle')<a href="{{ route('vehicles.show', $o->entity_id) }}">{{ $names['vehicle'][$o->entity_id] ?? '#'.$o->entity_id }}</a>@else<a href="{{ route('tps.show', $o->entity_id) }}">{{ $names['tps'][$o->entity_id] ?? '#'.$o->entity_id }}</a>@endif</td>
                    <td class="text-muted">{{ $attrLabel[$o->attribute] ?? $o->attribute }}</td><td>{{ $val }}</td>
                    <td class="text-right"><form method="post" action="{{ route('profiles.overrides.destroy', [$profile, $o]) }}">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline">delete</button></form></td></tr>
            @endforeach
            </tbody></table></div>
        <div class="px-4 pb-4">@include('partials.pager', ['paginator' => $sample])</div>
        @endif
    </section>

    <section class="card"><div class="card-h"><h2>Add overrides</h2><span class="text-xs text-muted">repeatable; the same attribute is overwritten, different attributes stack</span></div>
        <div class="grid gap-0 divide-y divide-line">
            <form method="post" action="{{ route('profiles.overrides.store', $profile) }}" class="card-b space-y-4">@csrf
                <input type="hidden" name="entity" value="vehicle">
                <h3 class="text-sm font-semibold text-navy-800">Vehicles</h3>
                <div class="grid gap-3 sm:grid-cols-4">
                    <div class="sm:col-span-4"><label class="label">1. Target: vehicle codes (leave empty to use the filters)</label><input class="input" name="codes" value="{{ old('codes') }}" placeholder="DTB-JP-001, CB-JP-014"></div>
                    <div><label class="label">Filter by type</label><select class="select" name="f_type"><option value="">—</option>@foreach ($types as $t)<option>{{ $t }}</option>@endforeach</select></div>
                    <div><label class="label">Filter by city</label><select class="select" name="f_kota"><option value="">—</option>@foreach ($kotas as $k)<option>{{ $k }}</option>@endforeach</select></div>
                    <div class="sm:col-span-2"><label class="label">Filter by depot</label><select class="select" name="f_depot"><option value="">—</option>@foreach ($depots as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
                </div>
                <div><span class="label">2. What to change (one or more)</span>
                    <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                        @foreach (['capacity_ton' => 'Capacity', 'active' => 'Active / inactive', 'depot_id' => 'Move depot', 'allow' => 'Service area', 'endpoint_ids' => 'End points'] as $v => $l)
                            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="attributes[]" value="{{ $v }}" data-reveal="#v-{{ $v }}">{{ $l }}</label>@endforeach
                    </div></div>
                <div id="v-capacity_ton" hidden><label class="label">New capacity (t)</label><input class="input max-w-[10rem]" name="capacity_value" type="number" step="0.1"></div>
                <div id="v-active" hidden><label class="label">Status</label><select class="select max-w-[12rem]" name="active_value"><option value="0">Inactive</option><option value="1">Active</option></select></div>
                <div id="v-depot_id" hidden><label class="label">Target depot</label><select class="select max-w-xs" name="depot_id">@foreach ($depots as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
                <div id="v-allow" hidden class="space-y-3 rounded-lg bg-slate-50 p-4 text-sm"><span class="label">New service area</span>
                    <select class="select max-w-xs" name="allow_kind"><option value="kota">Selected cities</option><option value="kecamatan">Selected districts (narrowing)</option><option value="provinsi">All of DKI Jakarta (widening)</option></select>
                    <div>@foreach ($kotas as $k)<label class="mr-4 inline-flex items-center gap-1.5"><input type="checkbox" name="allow_kota[]" value="{{ $k }}">{{ str_replace('Kota Adm. Jakarta ', '', $k) }}</label>@endforeach</div>
                    <input class="input" name="allow_kecamatan" list="kl" placeholder="Districts: Menteng, Senen"><datalist id="kl">@foreach ($kecList as $k)<option value="{{ $k }}">@endforeach</datalist>
                </div>
                <div id="v-endpoint_ids" hidden class="rounded-lg bg-slate-50 p-4 text-sm"><span class="label">Allowed end points</span>@foreach ($endpoints as $e)<label class="mr-4 inline-flex items-center gap-1.5"><input type="checkbox" name="endpoint_allow[]" value="{{ $e->id }}">{{ $e->name }}</label>@endforeach</div>
                <button class="btn btn-primary">Apply to vehicles</button>
            </form>
            <form method="post" action="{{ route('profiles.overrides.store', $profile) }}" class="card-b space-y-4">@csrf
                <input type="hidden" name="entity" value="tps">
                <h3 class="text-sm font-semibold text-navy-800">TPS</h3>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="sm:col-span-3"><label class="label">1. Target: TPS IDs (leave empty to use the filters)</label><input class="input" name="ids" placeholder="12, 45, 301"></div>
                    <div><label class="label">Filter by city</label><select class="select" name="f_kota"><option value="">—</option>@foreach ($kotas as $k)<option>{{ $k }}</option>@endforeach</select></div>
                    <div><label class="label">Filter by district</label><select class="select" name="f_kecamatan"><option value="">—</option>@foreach ($kecList as $k)<option>{{ $k }}</option>@endforeach</select></div>
                </div>
                <div><span class="label">2. What to change</span><div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="attributes[]" value="demand_ton" data-reveal="#t-demand">Waste</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="attributes[]" value="active" data-reveal="#t-active">Active / inactive</label></div></div>
                <div id="t-demand" hidden class="grid gap-3 sm:grid-cols-2"><div><label class="label">Factor (e.g. 1.2 = +20%)</label><input class="input" name="factor" type="number" step="0.05"></div><div><label class="label">…or a fixed value (t)</label><input class="input" name="demand_value" type="number" step="0.1"></div></div>
                <div id="t-active" hidden><select class="select max-w-[12rem]" name="active_value"><option value="0">Inactive</option><option value="1">Active</option></select></div>
                <button class="btn btn-primary">Apply to TPS</button>
            </form>
        </div></section>
</div>

<div class="space-y-6">
    <section class="card"><div class="card-h"><h2>Capacity check</h2></div>
        @if ($feasError)<div class="card-b"><div class="alert alert-warn">The solver API is not running, so the capacity check is unavailable.<div class="mt-1 text-xs opacity-80">{{ $feasError }}</div></div></div>
        @else
        <table class="tbl"><thead><tr><th>City</th><th class="text-right">Waste</th><th class="text-right">Capacity</th><th></th></tr></thead><tbody>
            @foreach ($feasibility['per_kota'] as $r)
                <tr><td>{{ str_replace('Kota Adm. Jakarta ', '', $r['kota']) }}</td><td class="text-right tabular-nums">{{ Number::format($r['demand_ton'], 0, locale: 'en') }}</td><td class="text-right tabular-nums">{{ Number::format($r['capacity_ton'], 0, locale: 'en') }}</td>
                    <td class="text-right">@if ($r['ratio'] === null)—@elseif ($r['ratio'] < 1)<span class="badge badge-red">{{ Number::format($r['ratio'], 2, locale: 'en') }}×</span>@elseif ($r['ratio'] < 1.3)<span class="badge badge-orange">{{ Number::format($r['ratio'], 2, locale: 'en') }}×</span>@else<span class="badge badge-green">{{ Number::format($r['ratio'], 2, locale: 'en') }}×</span>@endif</td></tr>
            @endforeach</tbody></table>
        <div class="border-t border-line px-5 py-3 text-xs text-muted">Capacity = total load of every trip by vehicles allowed to reach that city (t). Below 1× some TPS are certainly unserved; 1–1.3× usually still falls short because of packing &amp; distance.
            @if ($feasibility['total']['excluded']) <div class="mt-1 text-orange-700">{{ count($feasibility['total']['excluded']) }} TPS cannot be served by any vehicle.</div>@endif
            @if ($feasibility['total']['invalid_vehicles']) <div class="mt-1 text-orange-700">{{ count($feasibility['total']['invalid_vehicles']) }} invalid vehicles.</div>@endif</div>
        @endif</section>
    @if ($runs->isNotEmpty())<section class="card"><div class="card-h"><h2>Recent runs</h2></div><table class="tbl"><tbody>
        @foreach ($runs as $r)<tr><td>{{ $r->methodLabel() }}</td><td>@include('partials.status', ['run' => $r])</td><td class="text-right"><a href="{{ route('runs.batch', $r->batch) }}">Open</a></td></tr>@endforeach</tbody></table></section>@endif
</div>
</div>
@endsection
