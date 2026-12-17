@extends('layouts.app')
@section('title', 'End points')
@section('content')
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div><h1>End points</h1><p class="mt-1 text-sm text-muted">Disposal facilities (not depots).</p></div>
    <a class="btn btn-primary no-underline" href="{{ route('endpoints.create') }}">+ Add end point</a>
</div>
<div class="grid gap-6 lg:grid-cols-2">
    <section class="card"><table class="tbl"><thead><tr><th>Name</th><th>Coordinates</th><th></th></tr></thead><tbody>
        @foreach ($endpoints as $e)
            <tr><td class="font-medium">{{ $e->name }}<div class="text-xs font-normal text-muted">{{ $e->notes }}</div></td><td class="text-muted">{{ $e->lat }}, {{ $e->lon }}</td>
                <td class="flex justify-end gap-3"><a href="{{ route('endpoints.edit', $e) }}">Edit</a>
                    <form method="post" action="{{ route('endpoints.destroy', $e) }}" data-confirm="Delete this end point?">@csrf @method('DELETE')<button class="text-red-700 hover:underline">Delete</button></form></td></tr>
        @endforeach</tbody></table></section>
    <div class="map" data-map-points='@json($mapPoints)'></div>
</div>
@endsection
