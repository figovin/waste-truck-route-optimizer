@extends('layouts.app')
@section('title', 'Optimize routes')
@section('content')
@php $val = fn ($k, $d = null) => old($k, $pre[$k] ?? $d); @endphp
<div class="mb-5"><h1>Optimize routes</h1><p class="mt-1 text-sm text-muted">Choose a preset, a scope and the methods. All methods run on the same data, one at a time, and are then compared.</p></div>
<section class="card mb-6"><div class="card-h"><h2>Scale presets</h2><span class="text-xs text-muted">Fills in the scope, methods and parameters below; you can still change all of them.</span></div>
    <div class="card-b grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($scales as $key => $sp)
            <a href="{{ route('runs.create', ['scale' => $key, 'profile' => $selected]) }}" class="rounded-xl border px-4 py-3 no-underline transition {{ $scale === $key ? 'border-brand-600 bg-white ring-1 ring-brand-600' : 'border-line bg-white/60 hover:border-brand-500' }}" @if ($scale === $key) aria-current="true" @endif>
                <span class="block font-semibold {{ $scale === $key ? 'text-brand-700' : 'text-navy-800' }}">{{ $sp['label'] }}</span>
                <span class="block text-xs text-muted">{{ $sp['desc'] }}</span></a>
        @endforeach
    </div>
    @if ($scale)<div class="border-t border-line px-5 py-2 text-xs text-muted">Preset <strong>{{ $scales[$scale]['label'] }}</strong> applied. <a href="{{ route('runs.create', ['profile' => $selected]) }}">Clear</a></div>@endif
</section>
<form method="post" action="{{ route('runs.store') }}" class="grid gap-6 lg:grid-cols-3">@csrf
<div class="space-y-6 lg:col-span-2">
    <section class="card"><div class="card-h"><h2>1. Scenario preset</h2></div><div class="card-b">
        <select class="select max-w-md" name="profile_id">@foreach ($profiles as $p)<option value="{{ $p->id }}" @selected(old('profile_id', $selected) == $p->id)>{{ $p->name }}@if ($p->is_default) (base)@endif</option>@endforeach</select></div></section>

    <section class="card"><div class="card-h"><h2>2. Scope</h2></div><div class="card-b space-y-4" data-toggle-group="mode">
        <label class="flex gap-2 text-sm"><input type="radio" name="mode" value="all" @checked($val('mode', 'all') === 'all')><span><strong>All routes for the day</strong>: the whole fleet (can be narrowed below).</span></label>
        <div data-show-when="mode" data-value="all" class="space-y-4 rounded-lg border border-line bg-slate-50 p-4">
            <div><span class="label">Cities</span>@foreach ($kotas as $k)<label class="mr-4 inline-flex items-center gap-1.5 text-sm"><input type="checkbox" name="kota[]" value="{{ $k }}" @checked(in_array($k, $val('kota', [])))>{{ str_replace('Kota Adm. Jakarta ', '', $k) }}</label>@endforeach</div>
            <div><label class="label">Districts</label><select class="select" name="kecamatan[]" multiple size="5">@foreach ($kecList as $k)<option @selected(in_array($k, $val('kecamatan', [])))>{{ $k }}</option>@endforeach</select><p class="hint">Hold Ctrl/⌘ to select several. Empty = all.</p></div>
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="label">Random sample of TPS (count)</label><input class="input" type="number" name="max_tps" min="1" value="{{ $val('max_tps') }}" placeholder="all"></div>
                <div><label class="label">Max vehicles per depot</label><input class="input" type="number" name="max_vehicles_per_depot" min="1" value="{{ $val('max_vehicles_per_depot') }}" placeholder="all"></div>
                <div><label class="label">Share of each depot's fleet</label><input class="input" type="number" name="vehicle_fraction" min="0.01" max="1" step="0.01" value="{{ $val('vehicle_fraction') }}" placeholder="1 (all)"></div>
            </div>
            <p class="hint">Gurobi is only realistic at small scale (about 15 TPS or fewer, with a limited fleet). Use the scale presets above to test all three methods.</p>
        </div>
        <label class="flex gap-2 text-sm"><input type="radio" name="mode" value="vehicle" @checked($val('mode') === 'vehicle')><span><strong>One vehicle</strong>: a route for one truck over the TPS it may serve.</span></label>
        <div data-show-when="mode" data-value="vehicle" hidden class="rounded-lg border border-line bg-slate-50 p-4"><label class="label">Vehicle code</label><input class="input max-w-xs" name="vehicle_code" list="vcodes" value="{{ old('vehicle_code') }}" placeholder="DTB-JP-001">
            <datalist id="vcodes">@foreach ($vehicles->take(800) as $v)<option value="{{ $v->code }}">{{ $v->type }}</option>@endforeach</datalist></div>
        <label class="flex gap-2 text-sm"><input type="radio" name="mode" value="tps" @checked($val('mode') === 'tps')><span><strong>One or more TPS</strong>: an ad-hoc pickup; the system picks from the 40 nearest vehicles allowed to serve them.</span></label>
        <div data-show-when="mode" data-value="tps" hidden class="rounded-lg border border-line bg-slate-50 p-4"><label class="label">TPS IDs (internal)</label><input class="input max-w-md" name="tps_ids" value="{{ old('tps_ids') }}" placeholder="12, 45"><p class="hint">The ID is shown on the TPS detail page. To pick the nearest vehicle, use LNS-SA or Gurobi.</p></div>
    </div></section>
</div>

<div class="space-y-6">
    <section class="card"><div class="card-h"><h2>3. Methods</h2></div><div class="card-b space-y-3 text-sm">
        @foreach ($methods as $k => $label)<label class="flex items-start gap-2"><input class="mt-1" type="checkbox" name="methods[]" value="{{ $k }}" @checked(in_array($k, $val('methods', ['greedy', 'lns_sa'])))>
            <span><strong>{{ $label }}</strong><span class="block text-xs text-muted">{{ ['greedy' => 'Fast, baseline quality.', 'lns_sa' => 'Iterative improvement; results vary by seed.', 'gurobi' => 'Exact reference; runs until optimal, or until you stop it and keep the best solution + gap.'][$k] }}</span></span></label>@endforeach
        <div class="pt-1"><label class="label">Seed</label><input class="input max-w-[10rem]" type="number" name="seed" value="{{ $val('seed', 1) }}"></div></div></section>

    <section class="card"><div class="card-h"><h2>4. LNS-SA</h2></div><div class="card-b space-y-3 text-sm" data-cooling>
        <p class="text-muted">Classic SA cooling: T<sub>k</sub> = T<sub>0</sub>·α<sup>k</sup>. The search stops when T ≤ T<sub>end</sub>.</p>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Cooling rate α</label><input class="input" type="number" step="any" min="0.5" max="0.9999999" name="cooling_rate" value="{{ $val('cooling_rate', 0.9998) }}"></div>
            <div><label class="label">T<sub>end</sub> / T<sub>0</sub></label><input class="input" type="number" step="any" min="0.0000001" max="0.5" name="end_temp_ratio" value="{{ $val('end_temp_ratio', 0.001) }}"></div>
        </div>
        <p class="hint" data-cooling-iters></p>
    </div></section>

    <section class="card"><div class="card-h"><h2>5. MILP / Gurobi</h2></div><div class="card-b space-y-3">
        <p class="text-sm text-muted">Runs until optimal (or until the gap is within the MIP gap below). Use "Stop" on the results page to end it early; the best solution so far and its gap are kept.</p>
        <label class="flex items-start gap-2 text-sm"><input class="mt-1" type="checkbox" name="gurobi_force" value="1" @checked(old('gurobi_force'))><span><strong>Force run even if the model is too large</strong>: skip the size check before building. A large model can use up the RAM and take very long just to build.</span></label>
        <div class="grid grid-cols-2 gap-3"><div><label class="label">MIP gap</label><input class="input" type="number" step="0.001" min="0" max="1" name="mip_gap" value="{{ $val('mip_gap', 0) }}"></div>
            <div><label class="label">Gurobi threads</label><input class="input" type="number" name="threads" min="1" value="{{ old('threads') }}" placeholder="auto"></div></div>
    </div></section>
    <button class="btn btn-primary w-full">Optimize</button>
</div>
</form>
<script>
    // iterations until T reaches T_end: ceil(ln(T_end/T0) / ln(α))
    document.querySelectorAll('[data-cooling]').forEach((box) => {
        const a = box.querySelector('[name=cooling_rate]'), r = box.querySelector('[name=end_temp_ratio]'), out = box.querySelector('[data-cooling-iters]');
        const show = () => {
            const n = Math.ceil(Math.log(+r.value) / Math.log(+a.value));
            out.textContent = Number.isFinite(n) && n > 0 ? `≈ ${n.toLocaleString('en-US')} iterations.` : '';
        };
        a.addEventListener('input', show); r.addEventListener('input', show); show();
    });
</script>
@endsection
