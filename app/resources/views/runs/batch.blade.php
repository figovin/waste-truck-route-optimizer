@extends('layouts.app')
@section('title', 'Method comparison')
@section('content')
@php
    $done = $runs->where('status', 'done');
    $complete = $done->filter(fn ($r) => ($r->summary['complete'] ?? false));
    $best = $complete->min('distance_km');
    $mip = $complete->where('method', 'gurobi')->sortBy('distance_km')->first();
    $pending = $runs->contains(fn ($r) => ! $r->isFinished());
    $nf = fn ($v, $d = 1) => $v === null ? '—' : Number::format($v, $d, locale: 'en');
@endphp
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div><a class="text-sm" href="{{ route('runs.index') }}">← All results</a><h1 class="mt-1">Method comparison</h1>
        <p class="mt-1 text-sm text-muted">Preset <a href="{{ route('profiles.show', $runs->first()->profile) }}">{{ $runs->first()->profile->name }}</a> · {{ $runs->first()->created_at->translatedFormat('d M Y H:i') }} · seed {{ $runs->first()->options['seed'] ?? '-' }}</p></div>
    <div class="flex gap-2">
        <a class="btn btn-primary no-underline" href="{{ route('runs.batch.map', $batch) }}">Map of all routes per method →</a>
        <a class="btn no-underline" href="{{ route('runs.create', ['profile' => $runs->first()->profile_id]) }}">Run again with this preset</a>
    </div>
</div>
@if ($pending)<div class="alert alert-warn mb-5" @if ($runs->firstWhere('status', 'running')) data-poll="{{ route('runs.status', $runs->firstWhere('status', 'running')) }}" @else data-poll="{{ route('runs.status', $runs->first()) }}" @endif>
    <span data-status>Waiting in queue…</span> The page refreshes by itself. The per-method map can already be opened; methods that finish first are shown first. Make sure the <code>queue</code> is running (<code>composer dev</code>).</div>@endif

<section class="card">
    <div class="overflow-x-auto"><table class="tbl">
        <thead><tr><th>Method</th><th>Status</th><th class="text-right">Total distance (km)</th><th class="text-right">vs best</th><th class="text-right">Gap vs MILP</th><th class="text-right">Routes</th><th class="text-right">Vehicles</th><th class="text-right">Served</th><th class="text-right">Utilization</th><th class="text-right">Settings</th><th class="text-right">Time (s)</th><th></th></tr></thead>
        <tbody>
        @foreach ($runs as $r)
            @php $s = $r->summary; $ok = $r->hasSolution(); $isC = $ok && ($s['complete'] ?? false); @endphp
            <tr>
                <td class="font-medium">{{ $r->methodLabel() }}</td>
                <td>@include('partials.status', ['run' => $r])</td>
                <td class="text-right tabular-nums font-semibold">{{ $ok ? $nf($r->distance_km) : '—' }}</td>
                <td class="text-right tabular-nums">@if ($isC && $best){{ $r->distance_km <= $best + 1e-6 ? '★ best' : '+'.$nf(($r->distance_km / $best - 1) * 100).'%' }}@else—@endif</td>
                <td class="text-right tabular-nums">@if ($isC && $mip && $r->method !== 'gurobi'){{ $nf(($r->distance_km / $mip->distance_km - 1) * 100, 2) }}%@elseif ($r->method === 'gurobi' && $ok){{ isset($r->meta['mip_gap']) ? $nf($r->meta['mip_gap'] * 100, 2).'% (solver)' : '—' }}@else—@endif</td>
                <td class="text-right tabular-nums">{{ $ok ? $s['routes'] : '—' }}</td><td class="text-right tabular-nums">{{ $ok ? $s['vehicles_used'] : '—' }}</td>
                <td class="text-right tabular-nums">@if ($ok){{ $nf($s['served_ton'], 0) }} t @if ($s['unserved_ton'] > 0)<span class="text-orange-700">(−{{ $nf($s['unserved_ton'], 0) }})</span>@endif @else—@endif</td>
                <td class="text-right tabular-nums">{{ $ok ? $nf($s['avg_utilization'] * 100, 0).'%' : '—' }}</td>
                <td class="whitespace-nowrap text-right tabular-nums text-muted">{{ $r->settingsLabel() }}</td>
                <td class="text-right tabular-nums">@if ($r->status === 'running')<span class="text-muted">{{ $nf($r->elapsedSeconds(), 0) }}…</span>@else{{ $nf($r->runtime_seconds) }}@endif</td>
                <td class="whitespace-nowrap text-right">
                    @if (in_array($r->status, ['queued', 'running'], true))
                        <form class="inline" method="post" action="{{ route('runs.cancel', $r) }}" data-confirm="{{ $r->status === 'running' ? 'Stop '.$r->methodLabel().'? The best solution so far is kept.' : 'Cancel this queued run?' }}">@csrf
                            <button class="btn btn-danger px-2 py-0.5 text-xs">{{ $r->status === 'running' ? 'Stop' : 'Cancel' }}</button></form>
                    @endif
                    <a href="{{ route('runs.show', $r) }}">Detail</a></td>
            </tr>
            @if ($r->status === 'failed')<tr><td colspan="12"><div class="alert alert-err">{{ $r->error }}</div></td></tr>@endif
        @endforeach
        </tbody></table></div>
    <div class="border-t border-line px-5 py-3 text-xs text-muted">Distances are only compared between solutions that <strong>serve every TPS</strong>. A solution that leaves TPS unserved looks shorter but is not equivalent. Every number is recomputed from the routes by an independent validator, not taken from the solver's own claim.</div>
</section>

@php $lns = $runs->firstWhere('method', 'lns_sa'); $gr = $runs->firstWhere('method', 'greedy'); @endphp
<div class="mt-6 grid items-start gap-6 lg:grid-cols-2">
    @if ($lns && $lns->status === 'done' && $lns->trace)
    <section class="card"><div class="card-h"><h2>LNS-SA convergence</h2><span class="text-xs text-muted">{{ Number::format($lns->meta['iterations'] ?? 0, locale: 'en') }} iterations · {{ $lns->meta['improvements'] ?? 0 }} improvements</span></div>
        <div class="card-b" data-trace='@json($lns->trace)'></div>
        <div class="border-t border-line px-5 py-3 text-xs text-muted">The line shows the best solution over time. LNS-SA does not guarantee the global optimum; only the empirical gap to the MILP can be reported, when the MILP finishes.</div></section>
    @endif
    @if ($lns && $gr && $lns->status === 'done' && $gr->status === 'done' && ($gr->summary['complete'] ?? false))
    <section class="card"><div class="card-h"><h2>Improvement over Nearest Neighbour</h2></div><div class="card-b">
        <div class="stat-n">{{ $nf(($gr->distance_km - $lns->distance_km) / $gr->distance_km * 100) }}%</div><div class="stat-l">shorter than NN ({{ $nf($gr->distance_km - $lns->distance_km, 0) }} km)</div>
        <p class="hint mt-3">NN is used as the starting solution of LNS-SA and as the baseline.</p></div></section>
    @endif
</div>
@php $warn = collect($runs->flatMap(fn ($r) => $r->meta['warnings'] ?? []))->unique(); @endphp
@if ($warn->isNotEmpty())<div class="alert alert-warn mt-6">@foreach ($warn as $w)<div>{{ $w }}</div>@endforeach</div>@endif
@endsection
