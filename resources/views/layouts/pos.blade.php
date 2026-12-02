<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-workspace.theme-head />

    <title>{{ $title ?? 'POS Terminal' }} · {{ config('restaurant.name') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="touch-workspace min-h-dvh bg-workspace text-workspace-ink antialiased max-lg:px-safe lg:h-screen lg:select-none lg:overflow-hidden">

    <div class="flex min-h-dvh flex-col lg:h-screen lg:overflow-hidden">

        {{-- Compact terminal status bar --}}
        <header class="flex min-h-16 shrink-0 flex-wrap items-center justify-between gap-2 border-b border-workspace-line bg-white px-4 py-2 max-lg:pt-[max(0.5rem,env(safe-area-inset-top))] sm:px-6 lg:flex-nowrap lg:gap-3">
            <div class="flex min-w-0 items-center gap-3">
                <span class="workspace-mark" aria-hidden="true">
                    {{ mb_substr(config('restaurant.name'), 0, 1) }}
                </span>

                <div class="min-w-0">
                    <h1 class="text-sm font-bold">Point of sale</h1>
                    <p class="hidden truncate text-xs text-workspace-muted sm:block">{{ config('restaurant.name') }}</p>
                </div>

                {{-- Shift status --}}
                <span @class([
                    'hidden items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold sm:inline-flex',
                    'bg-emerald-50 text-emerald-800' => $shiftOpen ?? false,
                    'bg-amber-50 text-amber-900' => ! ($shiftOpen ?? false),
                ])>
                    <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                    {{ ($shiftOpen ?? false) ? 'Shift open' : 'No shift open' }}
                </span>
            </div>

            <div class="flex min-w-0 flex-wrap items-center gap-2 sm:gap-3 lg:flex-nowrap">
                {{-- Active cashier --}}
                <div class="hidden items-center gap-2 lg:flex">
                    <span class="grid size-8 place-items-center rounded-full bg-service-soft text-xs font-bold text-service" aria-hidden="true">
                        {{ mb_strtoupper(mb_substr(auth()->user()?->name ?? 'CS', 0, 2)) }}
                    </span>
                    <span class="max-w-28">
                        <span class="block truncate text-xs font-semibold">{{ auth()->user()?->name ?? 'Cashier' }}</span>
                        <span class="block truncate text-xs text-workspace-muted">{{ auth()->user()?->role?->label() ?? 'Staff' }}</span>
                    </span>
                </div>

                {{-- MSSQL / network indicator --}}
                <span @class([
                    'inline-flex items-center gap-1.5 rounded-md bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-800' => ! ($mssqlConnected ?? true),
                    'hidden' => $mssqlConnected ?? true,
                ])>
                    <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                    Offline
                </span>

                <div class="hidden text-right xl:block">
                    <p class="text-sm font-semibold tabular-nums" x-data="{ time: '', clock: null, tick() { this.time = new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit' }) }, init() { this.tick(); this.clock = setInterval(() => this.tick(), 1000) }, destroy() { clearInterval(this.clock) } }" x-text="time">--:--:--</p>
                    <p class="text-xs text-workspace-muted">{{ now()->format('D, j M Y') }}</p>
                </div>
                <x-workspace.switcher />
                <x-workspace.appearance />
                @auth
                    <form method="POST" action="{{ route('staff.logout') }}">
                        @csrf
                        <button type="submit" class="workspace-button workspace-button--quiet">Sign out</button>
                    </form>
                @endauth
            </div>
        </header>

        {{-- Split-pane workspace: product grid + cart --}}
        <main class="flex min-h-0 min-w-0 flex-1 lg:overflow-hidden">
            {{ $slot }}
        </main>
    </div>

    {{-- Dedicated 80mm thermal receipt target. Hidden on screen, printed alone. --}}
    <div id="thermal-receipt-root" class="hidden print:block" aria-hidden="true">
        {!! $receipt ?? '' !!}
    </div>

    @livewireScripts
</body>
</html>
