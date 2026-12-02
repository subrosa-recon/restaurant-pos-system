<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-workspace.theme-head />
    <meta name="description" content="{{ $metaDescription ?? (request()->routeIs('staff.login') ? 'Sign in to the restaurant staff workspace.' : 'Browse the menu and order online — no account required.') }}">

    <title>{{ $title ?? config('restaurant.name') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="touch-workspace min-h-dvh bg-workspace text-workspace-ink antialiased">
    @if (request()->routeIs('staff.login'))
        <main class="min-h-dvh px-safe">
            {{ $slot }}
        </main>
    @else
    <div class="mx-auto flex min-h-dvh w-full max-w-3xl flex-col border-x border-workspace-line bg-white max-lg:px-safe">

        {{-- Sticky customer header: branding + table badge --}}
        <header class="sticky top-0 z-30 border-b border-workspace-line bg-white max-lg:pt-safe">
            @if (isset($header) && trim((string) $header) !== '')
                {{ $header }}
            @else
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span class="workspace-mark" aria-hidden="true">
                            {{ mb_substr(config('restaurant.name'), 0, 1) }}
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold tracking-tight text-slate-900">{{ config('restaurant.name') }}</p>
                            <p class="text-xs text-workspace-muted">Order online</p>
                        </div>
                    </div>

                    @if (! empty($tableNumber))
                        <span class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-service-soft px-3 py-1.5 text-xs font-semibold text-service-hover">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 9h16M4 15h16M10 3v18M14 3v18" />
                            </svg>
                            Table {{ $tableNumber }}
                        </span>
                    @else
                        <span class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-service-soft px-3 py-1.5 text-xs font-semibold text-service-hover">
                            Takeaway
                        </span>
                    @endif
                    <x-workspace.appearance />
                </div>
            @endif
        </header>

        {{-- Scrollable menu / checkout content --}}
        <main @class(['flex-1 px-4 pt-4 lg:pb-32', 'max-lg:pb-[calc(8rem+env(safe-area-inset-bottom))]' => isset($footer), 'max-lg:pb-safe' => ! isset($footer)])>
            {{ $slot }}
        </main>

        {{-- Fixed floating cart bar --}}
        @if (isset($footer) && trim((string) $footer) !== '')
            <div class="pointer-events-none fixed inset-x-0 bottom-0 z-40 mx-auto w-full max-w-3xl px-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
                <div class="pointer-events-auto">
                    {{ $footer }}
                </div>
            </div>
        @endif
    </div>
    @endif

    @livewireScripts
</body>
</html>
