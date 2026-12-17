@extends('layouts.app')
@section('title', 'TPS')
@section('content')
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div><h1>TPS</h1><p class="mt-1 text-sm text-muted">{{ Number::format($total, locale: 'en') }} points · total waste {{ Number::format($tons, 0, locale: 'en') }} t/day (SILIKA data).</p></div>
    <div class="flex gap-2"><a class="btn no-underline" href="{{ route('tps.import') }}">Import CSV</a><a class="btn btn-primary no-underline" href="{{ route('tps.create') }}">+ Add TPS</a></div>
</div>
<section class="card">
    <form method="get" class="card-h flex-wrap">
        <input class="input max-w-[16rem]" name="q" value="{{ request('q') }}" placeholder="Search TPS name…">
        <select name="kota" class="select max-w-[14rem]" onchange="this.form.submit()"><option value="">All cities</option>@foreach ($kotas as $k)<option @selected(request('kota') === $k)>{{ $k }}</option>@endforeach</select>
        <select name="kecamatan" class="select max-w-[13rem]" onchange="this.form.submit()"><option value="">All districts</option>@foreach ($kecs as $k)<option @selected(request('kecamatan') === $k)>{{ $k }}</option>@endforeach</select>
        <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="big" value="1" onchange="this.form.submit()" @checked(request('big'))> &gt; 10 ton</label>
        <button class="btn">Search</button>
    </form>
    <div class="overflow-x-auto"><table class="tbl">
        <thead><tr><th>Name</th><th>District</th><th class="text-right">Waste (t/day)</th><th>Type</th><th></th></tr></thead>
        <tbody>
        @forelse ($tps as $t)
            <tr><td><a class="font-medium" href="{{ route('tps.show', $t) }}">{{ $t->name }}</a>@if ($t->is_transit) <span class="badge badge-gray">transit</span>@endif</td>
                <td class="text-muted">{{ $t->kecamatan }} <span class="text-xs">· {{ str_replace('Kota Adm. Jakarta ', '', $t->kota) }}</span></td>
                <td class="text-right tabular-nums">{{ Number::format($t->demand_ton, 2, locale: 'en') }}@if ($t->demand_ton > 10) <span class="badge badge-orange ml-1" title="Larger than the biggest truck (10 t): split into several pickups">split</span>@endif</td>
                <td class="text-muted">{{ $t->tipe }}</td><td class="text-right"><a href="{{ route('tps.edit', $t) }}">Edit</a></td></tr>
        @empty <tr><td colspan="5" class="py-8 text-center text-muted">No TPS.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="px-4 pb-4">@include('partials.pager', ['paginator' => $tps])</div>
</section>
@endsection
