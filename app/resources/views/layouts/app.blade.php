<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Home') · Waste Truck Routing</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
@php
    $nav = [
        ['dashboard', 'Home', 'dashboard'],
        ['data', 'Data', 'depots.*|vehicles.*|tps.*|endpoints.*'],
        ['profiles.index', 'Preset', 'profiles.*'],
        ['runs.create', 'Optimize', 'runs.create'],
        ['runs.index', 'Results', 'runs.index|runs.show|runs.batch'],
        ['routes.index', 'Itinerary', 'routes.*'],
    ];
@endphp
<header class="bg-gradient-to-r from-navy-900 via-navy-800 to-brand-700 text-white shadow-md">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-8 gap-y-2 px-5 py-3">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3 text-white no-underline">
            <svg width="34" height="34" viewBox="0 0 34 34" fill="none" aria-hidden="true">
                <circle cx="17" cy="17" r="17" fill="#fff" fill-opacity=".14"/>
                <path d="M6 11.5h13.5v10H6z" fill="#7bc47f"/>
                <path d="M8.5 14h8.5M8.5 17h8.5" stroke="#fff" stroke-opacity=".7" stroke-width="1.1" stroke-linecap="round"/>
                <path d="M19.5 14.5h4.2l3.3 3.6v3.4h-7.5z" fill="#fff"/>
                <path d="M21 15.8h2.2l1.9 2.1H21z" fill="#1e3a5f"/>
                <circle cx="10.5" cy="22.5" r="2.3" fill="#f28a1e" stroke="#fff" stroke-width="1"/>
                <circle cx="23.5" cy="22.5" r="2.3" fill="#f28a1e" stroke="#fff" stroke-width="1"/>
            </svg>
            <span class="leading-tight">
                <span class="block text-[15px] font-semibold tracking-tight">Waste Truck Route Optimizer</span>
                <span class="block text-[11px] font-normal text-white/70">DKI Jakarta</span>
            </span>
        </a>
        <nav class="flex flex-wrap gap-1 md:ml-auto" aria-label="Main menu">
            @foreach ($nav as [$to, $label, $pattern])
                <a href="{{ route($to) }}" class="nav-link" @if (request()->routeIs(...explode('|', $pattern))) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
</header>

<main class="mx-auto max-w-7xl px-5 py-7">
    @foreach (['ok' => 'alert-ok', 'warn' => 'alert-warn', 'error' => 'alert-err'] as $k => $cls)
        @if (session($k))
            <div class="alert {{ $cls }} mb-5" role="status">{{ session($k) }}</div>
        @endif
    @endforeach
    @if ($errors->any())
        <div class="alert alert-err mb-5">
            <p class="font-medium">Please check the following:</p>
            <ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif
    @if (request()->routeIs('depots.*', 'vehicles.*', 'tps.*', 'endpoints.*'))
        @include('partials.data-tabs')
    @endif
    @yield('content')
</main>

</body>
</html>
