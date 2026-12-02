<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-workspace.theme-head />

    <title>{{ $title ?? 'Staff Back-Office' }} · {{ config('restaurant.name') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="touch-workspace min-h-dvh bg-workspace text-workspace-ink antialiased lg:h-full"
    x-data="{ mobileNavOpen: false }"
    x-on:livewire:navigated.window="mobileNavOpen = false"
    x-on:resize.window="if (matchMedia('(min-width: 64rem)').matches) mobileNavOpen = false"
    x-on:keydown.escape.window="mobileNavOpen = false">

    <a href="#workspace-content" class="sr-only z-[70] rounded-lg bg-white px-4 py-3 font-semibold text-service focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Skip to main content</a>
    <div class="flex min-h-screen">

        {{-- Mobile sidebar backdrop --}}
        <div
            x-cloak
            x-show="mobileNavOpen"
            x-transition.opacity
            class="fixed inset-0 z-40 bg-slate-950/45 lg:hidden"
            @click="mobileNavOpen = false"
            aria-hidden="true"
        ></div>

        {{-- Left navigation sidebar --}}
        <aside
            x-cloak
            id="staff-navigation"
            :class="mobileNavOpen ? 'max-lg:visible max-lg:translate-x-0' : 'max-lg:invisible max-lg:-translate-x-full'"
            x-trap.inert.noscroll="mobileNavOpen"
            class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] shrink-0 flex-col border-r border-workspace-line bg-white max-lg:pt-safe max-lg:pl-[env(safe-area-inset-left)] max-lg:motion-safe:transition-[translate,visibility] lg:sticky lg:top-0 lg:flex lg:h-screen lg:w-60"
            aria-label="Staff navigation"
        >
            <div class="flex min-h-18 shrink-0 items-center justify-between gap-3 border-b border-workspace-line px-5">
                <a href="{{ url('/') }}" class="flex min-w-0 items-center gap-2.5" wire:navigate>
                    <span class="workspace-mark" aria-hidden="true">
                        {{ mb_substr(config('restaurant.name'), 0, 1) }}
                    </span>
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-bold">{{ config('restaurant.name') }}</span>
                        <span class="block text-xs text-workspace-muted">Staff workspace</span>
                    </span>
                </a>

                <button type="button" class="grid min-h-11 min-w-11 place-items-center rounded-lg text-workspace-muted hover:bg-workspace lg:hidden" @click="mobileNavOpen = false" aria-label="Close navigation">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>

            @php
                $staffUser = auth()->user();
                $navigation = $staffUser
                    ? \App\Support\RolePermissions::navigationFor($staffUser->role)
                    : [];
            @endphp

            <nav class="flex-1 space-y-1 overflow-y-auto p-3 pt-5" aria-label="Workspaces">
                @if ($staffUser)
                    <p class="px-3 pb-2 text-xs font-semibold text-workspace-muted">Workspaces</p>
                @endif

                @foreach ($navigation as $item)
                    @php($active = request()->routeIs($item['route']) || ($item['route'] === 'setup.index' && request()->routeIs('setup.*')))
                    <a
                        href="{{ route($item['route']) }}"
                        wire:navigate
                        class="workspace-nav-link"
                        @if ($active) aria-current="{{ request()->routeIs($item['route']) ? 'page' : 'location' }}" @endif
                    >
                        <span class="grid size-5 shrink-0 place-items-center" aria-hidden="true">
                            @switch($item['icon'])
                                @case('receipt')
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6" /></svg>
                                    @break
                                @case('tables')
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 9h16v6H4zM7 15v5M17 15v5M7 9V5M17 9V5" /></svg>
                                    @break
                                @case('register')
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 10h16v10H4zM7 10V6h10v4M8 14h3M8 17h6" /></svg>
                                    @break
                                @case('flame')
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3s5 4 5 9a5 5 0 0 1-10 0c0-2 1-3.5 2-4.5 0 1.5 1 2.5 2 2.5 0-2.5 1-5 1-7z" /></svg>
                                    @break
                                @case('sliders')
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M4 7h10M18 7h2M4 17h2M10 17h10M14 4v6M8 14v6" /></svg>
                                    @break
                                @case('chart')
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5M4 19h16M8 16v-5M12 16V7M16 16v-3" /></svg>
                                    @break
                                @case('users')
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 20v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM17 11l2 2 4-4" /></svg>
                                    @break
                            @endswitch
                        </span>
                        {{ $item['label'] }}
                    </a>
                @endforeach
                @if ($staffUser?->isManagement())
                    <a href="{{ route('reports.audit-logs') }}" wire:navigate class="workspace-nav-link" @if (request()->routeIs('reports.audit-logs')) aria-current="page" @endif>
                        <span class="grid size-5 shrink-0 place-items-center" aria-hidden="true">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6M5 4h14v16H5zM8 8h8" /></svg>
                        </span>
                        Audit Logs
                    </a>
                @endif
            </nav>

            @if ($staffUser)
                <div class="border-t border-workspace-line p-4 pb-safe lg:hidden">
                    <p class="break-words text-sm font-semibold">{{ $staffUser->name }}</p>
                    <p class="mt-0.5 text-xs text-workspace-muted">{{ $staffUser->role->label() }}</p>
                    <form method="POST" action="{{ route('staff.logout') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="workspace-button workspace-button--secondary w-full">Sign out</button>
                    </form>
                </div>
            @endif
        </aside>

        {{-- Main column --}}
        <div class="flex min-w-0 flex-1 flex-col">

            <header class="sticky top-0 z-30 border-b border-workspace-line bg-white lg:hidden">
                <div class="pt-safe px-safe">
                    <div class="flex items-center justify-between gap-2 px-4 py-2">
                        <button type="button" class="grid min-h-11 min-w-11 shrink-0 place-items-center rounded-lg border border-workspace-line text-workspace-ink hover:bg-workspace" @click="mobileNavOpen = true" :aria-expanded="mobileNavOpen" aria-controls="staff-navigation" aria-label="Open navigation">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
                        </button>
                        <div class="min-w-0 flex-1 pl-1"><p class="truncate text-sm font-bold">{{ config('restaurant.name') }}</p><p class="truncate text-xs text-workspace-muted">{{ $title ?? 'Dashboard' }}</p></div>
                        <x-workspace.appearance />
                    </div>
                </div>
            </header>

            {{-- Desktop top bar --}}
            <header class="sticky top-0 z-30 hidden min-h-18 shrink-0 items-center justify-between gap-3 border-b border-workspace-line bg-white px-6 lg:flex xl:px-8">
                <div class="flex min-w-0 items-center gap-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold">{{ $title ?? 'Dashboard' }}</p>
                        <p class="truncate text-xs text-workspace-muted"><time datetime="{{ now()->toDateString() }}">{{ now()->format('D, j M Y') }}</time></p>
                    </div>
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    <x-workspace.appearance />
                    @if ($staffUser)
                        <div class="flex items-center gap-2 pr-2">
                            <span class="grid size-8 place-items-center rounded-full bg-service-soft text-xs font-bold text-service" aria-hidden="true">{{ mb_strtoupper(mb_substr($staffUser->name, 0, 1)) }}</span>
                            <span class="max-w-40">
                                <span class="block truncate text-xs font-semibold text-slate-800">{{ $staffUser->name }}</span>
                                <span class="block truncate text-xs text-workspace-muted">{{ $staffUser->role->label() }}</span>
                            </span>
                        </div>
                        <form method="POST" action="{{ route('staff.logout') }}">
                            @csrf
                            <button type="submit" class="workspace-button workspace-button--quiet">
                                Sign out
                            </button>
                        </form>
                    @endif
                </div>
            </header>

            {{-- Page content --}}
            <main id="workspace-content" tabindex="-1" class="min-w-0 flex-1 px-4 py-6 pb-safe sm:px-6 sm:py-8 xl:px-8">
                {{ $slot }}
            </main>
        </div>
    </div>

    @livewireScripts
</body>
</html>
