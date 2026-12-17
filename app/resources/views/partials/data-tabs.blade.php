@php
    $tabs = [
        ['depots', 'Depot / Satpel', \App\Models\Depot::count(), 'Where the fleet is parked'],
        ['vehicles', 'Vehicles', \App\Models\Vehicle::count(), 'Fleet & per-truck rules'],
        ['tps', 'TPS', \App\Models\Tps::count(), 'Pickup points'],
        ['endpoints', 'End points', \App\Models\EndPoint::count(), 'Disposal destinations'],
    ];
@endphp
<div class="mb-6">
    <div class="mb-3 flex items-baseline justify-between"><span class="text-xs font-semibold uppercase tracking-wide text-muted">Base data</span>
        <span class="text-xs text-muted">Changes here apply to every preset. For scenarios, use a <a href="{{ route('profiles.index') }}">Preset</a>.</span></div>
    <nav class="grid grid-cols-2 gap-2 sm:grid-cols-4" aria-label="Data">
        @foreach ($tabs as [$key, $label, $n, $hint])
            @php $on = request()->routeIs("$key.*"); @endphp
            <a href="{{ route("$key.index") }}" @if ($on) aria-current="page" @endif
               class="rounded-xl border px-4 py-3 no-underline transition {{ $on ? 'border-brand-600 bg-white shadow-sm ring-1 ring-brand-600' : 'border-line bg-white/60 hover:border-brand-500 hover:bg-white' }}">
                <span class="flex items-baseline justify-between gap-2"><span class="font-semibold {{ $on ? 'text-brand-700' : 'text-navy-800' }}">{{ $label }}</span><span class="tabular-nums text-sm text-muted">{{ Number::format($n, locale: 'en') }}</span></span>
                <span class="block text-xs text-muted">{{ $hint }}</span>
            </a>
        @endforeach
    </nav>
</div>
