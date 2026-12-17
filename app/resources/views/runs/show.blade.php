@extends('layouts.app')
@section('title', $run->methodLabel())
@section('content')
@php $s = $run->summary; $m = $run->meta ?? []; $nf = fn ($v, $d = 1) => $v === null ? '—' : Number::format($v, $d, locale: 'en'); @endphp
<div class="mb-5 flex flex-wrap items-start justify-between gap-3">
    <div><a class="text-sm" href="{{ route('runs.batch', $run->batch) }}">← Comparison</a><h1 class="mt-1">{{ $run->methodLabel() }}</h1>
        <p class="mt-1 text-sm text-muted">Preset {{ $run->profile->name }} · @include('partials.status', ['run' => $run])</p></div>
    <div class="flex gap-2">@if ($run->status === 'done')<a class="btn no-underline" href="{{ route('runs.map', $run) }}">Map of all routes</a><a class="btn btn-primary no-underline" href="{{ route('routes.index', ['run' => $run->id]) }}">Itinerary →</a>@endif
        @if (in_array($run->status, ['queued', 'running'], true))<form method="post" action="{{ route('runs.cancel', $run) }}" data-confirm="{{ $run->status === 'running' ? 'Stop this run? The best solution so far is kept.' : 'Cancel this queued run?' }}">@csrf<button class="btn btn-danger">{{ $run->status === 'running' ? 'Stop' : 'Cancel' }}</button></form>@endif
        <form method="post" action="{{ route('runs.destroy', $run) }}" data-confirm="Delete this result?">@csrf @method('DELETE')<button class="btn btn-danger">Delete</button></form></div>
</div>

@if (! $run->isFinished())<div class="alert alert-warn" data-poll="{{ route('runs.status', $run) }}"><span data-status>Waiting…</span></div>
@elseif ($run->status === 'failed')<div class="alert alert-err">{{ $run->error }}</div>
@elseif ($run->status === 'cancelled')<div class="alert alert-warn">This run was cancelled before it started.</div>
@else
<div class="grid grid-cols-2 gap-4 md:grid-cols-4">
    @foreach ([['Total distance', $nf($run->distance_km).' km'], ['Routes / vehicles', $s['routes'].' / '.$s['vehicles_used']], ['Served', $nf($s['served_ton'], 0).' t'], ['Average utilization', $nf($s['avg_utilization'] * 100, 0).'%'],
        ['Compute time', $nf($run->runtime_seconds).' s'], ['Solver status', $run->solver_status], ['Unserved', $nf($s['unserved_ton'], 1).' t'], ['Validation', $s['feasible'] ? 'feasible ✓' : 'violated']] as [$l, $v])
        <div class="stat"><div class="stat-n !text-xl">{{ $v }}</div><div class="stat-l">{{ $l }}</div></div>@endforeach
</div>
<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="card"><div class="card-h"><h2>Details</h2></div><dl class="grid grid-cols-2 gap-x-6 gap-y-3 p-5 text-sm">
        @foreach ([['Nodes (TPS + chunks)', $m['nodes'] ?? '—'], ['Trips available', $m['trips_available'] ?? '—'], ['Idle vehicles', $m['idle_vehicles'] ?? '—'], ['0 t TPS skipped', $m['skipped_zero_demand'] ?? '—'],
            ['Distance source', ($m['matrix']['source'] ?? '—').(($m['matrix']['cached'] ?? false) ? ' (cache)' : '')], ['Unreachable pairs', $m['matrix']['unreachable_pairs'] ?? 0]] as [$l, $v])
            <div><dt class="label">{{ $l }}</dt><dd>{{ $v }}</dd></div>@endforeach
        @if ($run->method === 'gurobi')
            <div><dt class="label">MIP gap</dt><dd>{{ isset($m['mip_gap']) ? $nf($m['mip_gap'] * 100, 2).'%' : '—' }}</dd></div><div><dt class="label">Lower bound</dt><dd>{{ $nf($m['best_bound'] ?? null, 1) }} km</dd></div>
            <div><dt class="label">Model build</dt><dd>{{ $nf($m['build_seconds'] ?? null, 1) }} s</dd></div>
            <div><dt class="label">Size check</dt><dd>{{ ! empty($m['forced']) ? 'skipped (forced)' : 'passed' }}</dd></div>
            <div><dt class="label">Variables / constraints</dt><dd>{{ $nf($m['variables'] ?? null, 0) }} / {{ $nf($m['constraints'] ?? null, 0) }}</dd></div><div><dt class="label">Virtual vehicles</dt><dd>{{ $m['virtual_vehicles'] ?? '—' }}</dd></div>
        @elseif ($run->method === 'lns_sa')
            <div><dt class="label">Iterations</dt><dd>{{ $nf($m['iterations'] ?? null, 0) }}</dd></div><div><dt class="label">T₀</dt><dd>{{ $m['T0'] ?? '—' }}</dd></div>
            <div><dt class="label">Accepted / improvements</dt><dd>{{ $nf($m['accepted'] ?? null, 0) }} / {{ $m['improvements'] ?? '—' }}</dd></div><div><dt class="label">Seed</dt><dd>{{ $m['seed'] ?? '—' }}</dd></div>
            <div><dt class="label">Cooling rate α</dt><dd>{{ $m['cooling_rate'] ?? '—' }}</dd></div>
            <div><dt class="label">Stopped by</dt><dd>{{ ['temperature' => 'end temperature reached', 'cancelled' => 'stopped by hand'][$m['stopped_by'] ?? ''] ?? '—' }}</dd></div>
            <div><dt class="label">T end / T final</dt><dd>{{ $m['T_end'] ?? '—' }} / {{ $m['T_final'] ?? '—' }}</dd></div>
        @endif</dl></section>
    @if ($run->trace && count($run->trace) > 1)<section class="card"><div class="card-h"><h2>Convergence</h2></div><div class="card-b" data-trace='@json($run->trace)'></div></section>@endif
</div>
@if ($run->solver_status === 'cancelled')
    <div class="alert alert-warn mt-6">Run stopped by hand after {{ $nf($run->runtime_seconds) }} s. @if ($s['routes'] > 0)This is the best solution at the moment it was stopped @if ($run->method === 'gurobi')(gap {{ isset($m['mip_gap']) ? $nf($m['mip_gap'] * 100, 2).'%' : '—' }})@endif, not an optimal solution.@else There was no solution yet when it was stopped{{ ($m['stopped_in'] ?? '') === 'build' ? ' (the model was still being built)' : '' }}.@endif</div>
@endif
@if ($run->solver_status === 'memory_limit')
    <div class="alert alert-warn mt-6">Gurobi reached its memory limit ({{ $nf($m['soft_mem_limit_gb'] ?? null, 1) }} GB) after {{ $nf($run->runtime_seconds) }} s and stopped. @if ($s['routes'] > 0)This is its best solution at that moment (gap {{ isset($m['mip_gap']) ? $nf($m['mip_gap'] * 100, 2).'%' : '—' }}), not an optimal solution.@else It had not found a solution yet.@endif</div>
@endif
@if ($run->solver_status === 'infeasible' || $run->solver_status === 'too_large')
    <div class="alert alert-warn mt-6">
        @if ($run->solver_status === 'infeasible') Gurobi proved the model <strong>infeasible</strong> with this configuration (capacity or service areas are not enough for every TPS).
        @else The model is too large for MILP (about {{ $nf($m['variables_estimated'] ?? null, 0) }} variables, limit {{ $nf($m['max_variables'] ?? null, 0) }}), so it was not built. Narrow the scope (TPS sample, max vehicles per depot), or tick "Force run even if the model is too large" on the Optimize page. @endif</div>
@endif
@if ($run->unserved)
<section class="card mt-6"><div class="card-h"><h2>Unserved TPS <span class="badge badge-orange ml-1">{{ count($run->unserved) }}</span></h2></div>
    <div class="max-h-72 overflow-auto"><table class="tbl"><thead><tr><th>TPS</th><th class="text-right">Tons</th><th>Reason</th></tr></thead><tbody>
        @foreach (array_slice($run->unserved, 0, 200) as $u)<tr><td>{{ $u['name'] }}</td><td class="text-right tabular-nums">{{ $nf($u['demand_ton'], 2) }}</td><td class="text-muted">{{ $u['reason'] }}</td></tr>@endforeach</tbody></table></div></section>
@endif
@if (! empty($s['violations']))<div class="alert alert-err mt-6"><p class="font-medium">Constraint violations found by the validator:</p>@foreach ($s['violations'] as $v)<div>{{ $v }}</div>@endforeach</div>@endif
@endif
@endsection
