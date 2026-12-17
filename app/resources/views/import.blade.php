@extends('layouts.app')
@section('title', $title)
@section('content')
<a href="{{ $back }}" class="text-sm">← Back</a>
<h1 class="mb-5 mt-1">{{ $title }}</h1>
<div class="grid gap-6 lg:grid-cols-2">
    <section class="card"><form method="post" action="{{ $action }}" enctype="multipart/form-data" class="card-b space-y-4">@csrf
        <div><label class="label" for="file">CSV file</label><input class="input" type="file" id="file" name="file" accept=".csv,.txt" required></div>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="strict" value="1" class="mt-1"><span><strong>Strict mode</strong>: cancel the whole import if any row fails.</span></label>
        <button class="btn btn-primary">Import</button>
    </form></section>
    <section class="card"><div class="card-h"><h2>Format</h2></div><div class="card-b space-y-3 text-sm">
        <p><span class="label">Columns</span>{{ $columns }}</p>
        <pre class="overflow-x-auto rounded-lg bg-slate-50 p-3 text-xs">{{ $example }}</pre>
        @if ($types)<p class="text-muted">Recognised types: {{ implode(', ', $types) }}. Capacity is filled in from the type when its column is empty.</p>@endif
        <p class="text-muted">Rows that fail validation are reported with their line number; the other rows are still imported (unless strict mode is on).</p>
    </div></section>
</div>
@if (session('report'))
    @php $rep = session('report'); @endphp
    <section class="card mt-6"><div class="card-h"><h2>Import result</h2>
        <span class="flex gap-2"><span class="badge badge-green">{{ $rep['created'] }} imported</span><span class="badge badge-gray">{{ $rep['skipped'] }} skipped</span><span class="badge {{ count($rep['errors']) ? 'badge-red' : 'badge-gray' }}">{{ count($rep['errors']) }} failed</span></span></div>
        @if ($rep['errors'])<table class="tbl"><thead><tr><th class="w-24">Line</th><th>Reason</th></tr></thead><tbody>
            @foreach (array_slice($rep['errors'], 0, 200) as [$line, $msg])<tr><td>{{ $line }}</td><td>{{ $msg }}</td></tr>@endforeach</tbody></table>@endif
    </section>
@endif
@endsection
