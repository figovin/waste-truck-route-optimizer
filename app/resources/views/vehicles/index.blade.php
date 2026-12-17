@extends('layouts.app')
@section('title', 'Vehicles')
@section('content')
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div><h1>Vehicles</h1><p class="mt-1 text-sm text-muted">{{ Number::format($total, locale: 'en') }} registered. Service area and end points are set per vehicle.</p></div>
    <div class="flex flex-wrap gap-2">
        <a class="btn no-underline" href="{{ route('vehicles.import') }}">Import CSV</a>
        <a class="btn btn-primary no-underline" href="{{ route('vehicles.create') }}">+ Add vehicle</a>
    </div>
</div>
<section class="card">
    <form method="get" class="card-h flex-wrap">
        <input class="input max-w-[14rem]" name="q" value="{{ request('q') }}" placeholder="Search code…">
        <select name="type" class="select max-w-[13rem]" onchange="this.form.submit()"><option value="">All types</option>@foreach ($types as $t)<option @selected(request('type') === $t)>{{ $t }}</option>@endforeach</select>
        <select name="kota" class="select max-w-[14rem]" onchange="this.form.submit()"><option value="">All cities</option>@foreach ($kotas as $k)<option @selected(request('kota') === $k)>{{ $k }}</option>@endforeach</select>
        <select name="depot" class="select max-w-[13rem]" onchange="this.form.submit()"><option value="">All depots</option>@foreach ($depots as $d)<option value="{{ $d->id }}" @selected(request('depot') == $d->id)>{{ $d->name }}</option>@endforeach</select>
        <button class="btn">Search</button>
    </form>
    <div class="overflow-x-auto"><table class="tbl">
        <thead><tr><th>Code</th><th>Type</th><th class="text-right">Capacity (t)</th><th>Depot</th><th>Service area</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($vehicles as $v)
            <tr>
                <td><a class="font-medium" href="{{ route('vehicles.show', $v) }}">{{ $v->code }}</a></td>
                <td>{{ $v->type }}</td><td class="text-right tabular-nums">{{ $v->capacity_ton }}</td>
                <td>@if ($v->depot)<a href="{{ route('depots.show', $v->depot) }}">{{ $v->depot->name }}</a>@else<span class="badge badge-red">no depot</span>@endif</td>
                <td class="text-muted">{{ $v->region_mode === 'default' ? str_replace('Kota Adm. ', '', (string) $v->kota) : 'custom' }}</td>
                <td>@if ($v->active)<span class="badge badge-green">active</span>@else<span class="badge badge-gray">inactive</span>@endif</td>
            </tr>
        @empty <tr><td colspan="6" class="py-8 text-center text-muted">No vehicles.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="px-4 pb-4">@include('partials.pager', ['paginator' => $vehicles])</div>
</section>

<section class="card mt-6">
    <div class="card-h"><h2>Create the fleet from DLH data</h2></div>
    <form method="post" action="{{ route('vehicles.seed') }}" class="card-b flex flex-wrap items-end gap-3">@csrf
        <p class="max-w-xl text-sm text-muted">Creates any missing vehicles to match the per-region counts in "Data Kendaraan Angkutan Sampah 2026" and spreads them evenly over the Satpel of their city. Kepulauan Seribu, UPS BA and UPST are left out because they have no Satpel or road link.</p>
        <button class="btn">Create</button>
    </form>
</section>
@endsection
