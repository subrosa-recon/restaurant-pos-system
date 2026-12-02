<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-workspace.theme-head />

    <title>{{ $title ?? 'Kitchen Display' }} · {{ config('restaurant.name') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="touch-workspace min-h-dvh bg-workspace text-workspace-ink antialiased max-lg:px-safe">

    <div
        class="flex min-h-screen flex-col"
        x-data="{
            now: new Date(),
            soundOn: localStorage.getItem('kds_sound_enabled') !== 'false' && JSON.parse(localStorage.getItem('kds.soundOn') ?? 'true'),
            init() {
                this.tick();
                this.clock = setInterval(() => this.tick(), 1000);
            },
            tick() { this.now = new Date(); },
            toggleSound() {
                this.soundOn = ! this.soundOn;
                localStorage.setItem('kds.soundOn', JSON.stringify(this.soundOn));
                localStorage.setItem('kds_sound_enabled', String(this.soundOn));
                window.dispatchEvent(new CustomEvent('kds-sound-toggled', { detail: { enabled: this.soundOn } }));
            },
            destroy() { clearInterval(this.clock); },
            clock: null,
        }"
    >

        {{-- Kitchen station bar --}}
        <header class="flex min-h-16 shrink-0 flex-wrap items-center justify-between gap-2 border-b border-workspace-line bg-white px-4 py-2 max-lg:pt-[max(0.5rem,env(safe-area-inset-top))] sm:px-6 lg:flex-nowrap lg:gap-4">
            <div class="flex min-w-0 items-center gap-3">
                <span class="workspace-mark" aria-hidden="true">{{ mb_substr(config('restaurant.name'), 0, 1) }}</span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-bold">Kitchen</p>
                    <p class="truncate text-xs text-workspace-muted">
                        {{ $station ?? 'All Stations' }}
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 sm:gap-3 lg:flex-nowrap">
                {{-- Connection indicator --}}
                <span @class([
                    'inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold',
                    'bg-emerald-50 text-emerald-800' => $mssqlConnected ?? true,
                    'bg-rose-50 text-rose-800' => ! ($mssqlConnected ?? true),
                ])>
                    <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                    {{ ($mssqlConnected ?? true) ? 'Live' : 'Offline' }}
                </span>

                @auth
                    <div class="hidden items-center gap-2 xl:flex">
                        <span class="grid size-8 place-items-center rounded-full bg-service-soft text-xs font-bold text-service" aria-hidden="true">
                            {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                        </span>
                        <span class="max-w-32">
                            <span class="block truncate text-xs font-semibold">{{ auth()->user()->name }}</span>
                            <span class="block truncate text-xs text-workspace-muted">{{ auth()->user()->role->label() }}</span>
                        </span>
                    </div>
                @endauth

                {{-- Sound alert toggle --}}
                <button
                    type="button"
                    class="workspace-filter"
                    @click="toggleSound()"
                    :aria-pressed="soundOn"
                    aria-label="Toggle kitchen sound alerts"
                >
                    <template x-if="soundOn">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5 6 9H3v6h3l5 4zM16 9a4 4 0 0 1 0 6M19 6a8 8 0 0 1 0 12" /></svg>
                    </template>
                    <template x-if="! soundOn">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5 6 9H3v6h3l5 4zM17 9l4 6M21 9l-4 6" /></svg>
                    </template>
                    <span x-text="soundOn ? 'Sound on' : 'Muted'" class="hidden sm:inline">Sound on</span>
                </button>

                {{-- Live ticking clock --}}
                <div class="hidden px-2 text-right lg:block">
                    <p class="text-sm font-bold leading-none tabular-nums" x-text="now.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit' })">--:--:--</p>
                    <p class="mt-0.5 text-xs text-workspace-muted" x-text="now.toLocaleDateString('en-GB', { weekday: 'short', day: '2-digit', month: 'short' })">---</p>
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

        {{-- Ticket grid --}}
        <main class="min-w-0 flex-1 p-4 max-lg:pb-safe sm:p-6 xl:p-8">
            {{ $slot }}
        </main>
    </div>

    @livewireScripts
</body>
</html>
