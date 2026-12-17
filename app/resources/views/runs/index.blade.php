@extends('layouts.app')
@section('title', 'Results')
@section('content')
<div class="mb-5 flex items-end justify-between"><div><h1>Results</h1><p class="mt-1 text-sm text-muted">Each card is one experiment; the methods run together are compared on its detail page.</p></div>
    <a class="btn btn-primary no-underline" href="{{ route('runs.create') }}">+ New run</a></div>
@forelse ($batches as $b)
    @php $rs = $runs[$b->batch] ?? collect(); $first = $rs->first(); @endphp
    <section class="card mb-4">
        <div class="card-h"><div><a class="font-medium" href="{{ route('runs.batch', $b->batch) }}">{{ $first?->profile->name }}</a>
                <span class="ml-2 text-xs text-muted">{{ $first?->created_at->translatedFormat('d M Y H:i') }} · {{ $first?->scope['mode'] ?? '' }}</span></div>
            <a href="{{ route('runs.batch', $b->batch) }}" class="text-sm">Compare →</a></div>
        <table class="tbl"><tbody>@foreach ($rs as $r)
            <tr><td class="w-56">{{ $r->methodLabel() }}</td><td>@include('partials.status', ['run' => $r])</td>
                <td class="text-right tabular-nums">{{ $r->distance_km !== null ? Number::format($r->distance_km, 1, locale: 'en').' km' : '' }}</td>
                <td class="text-right tabular-nums text-muted">{{ $r->runtime_seconds !== null ? Number::format($r->runtime_seconds, 1, locale: 'en').' s' : '' }}</td></tr>@endforeach</tbody></table>
    </section>
@empty <div class="card card-b text-sm text-muted">No runs yet.</div>
@endforelse
<div>@include('partials.pager', ['paginator' => $batches])</div>
@endsection
