@extends('layouts.app')
@section('title', 'Scenario presets')
@section('content')
<div class="mb-5"><h1>Scenario presets</h1>
    <p class="mt-1 max-w-3xl text-sm text-muted">A preset stores only the <em>differences</em> from the base data (capacity, service area, waste, trip settings). The base data never changes, so you can experiment freely, and when real data arrives you just create a new preset.</p></div>
<div class="grid gap-6 lg:grid-cols-3">
    <section class="card lg:col-span-2"><table class="tbl"><thead><tr><th>Preset</th><th>Derived from</th><th class="text-right">Overrides</th><th class="text-right">Runs</th><th></th></tr></thead><tbody>
        @foreach ($profiles as $p)
            <tr><td><a class="font-medium" href="{{ route('profiles.show', $p) }}">{{ $p->name }}</a> @if ($p->is_default)<span class="badge badge-green">base</span>@endif
                    <div class="text-xs text-muted">{{ $p->description }}</div></td>
                <td class="text-muted">{{ $p->parent?->name ?? '—' }}</td><td class="text-right tabular-nums">{{ $p->overrides_count }}</td><td class="text-right tabular-nums">{{ $p->runs_count }}</td>
                <td class="text-right"><a href="{{ route('runs.create', ['profile' => $p->id]) }}">Optimize →</a></td></tr>
        @endforeach</tbody></table></section>
    <section class="card"><div class="card-h"><h2>New preset</h2></div>
        <form method="post" action="{{ route('profiles.store') }}" class="card-b space-y-3">@csrf
            <div><label class="label">Name</label><input class="input" name="name" required placeholder="2 trips, Tronton +2"></div>
            <div><label class="label">Copy from</label><select class="select" name="from">@foreach ($profiles as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
            <div><label class="label">Description</label><textarea class="textarea" name="description" rows="2"></textarea></div>
            <button class="btn btn-primary">Create preset</button></form></section>
</div>
@endsection
