@props(['current'])

@php
    $sections = [
        'setup.index' => 'Overview',
        'setup.categories' => 'Categories',
        'setup.menu-items' => 'Menu items',
        'setup.modifiers' => 'Modifiers',
        'setup.inventory' => 'Inventory',
        'setup.tables' => 'Tables & QR',
        'setup.promos' => 'Promo codes',
        'setup.settings' => 'Settings',
    ];
@endphp

<details class="group rounded-xl border border-workspace-line bg-white sm:hidden" x-data x-on:livewire:navigating.window="$el.open = false">
    <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-semibold [&::-webkit-details-marker]:hidden">
        <span><span class="font-normal text-workspace-muted">Setup /</span> {{ $sections[$current] }}</span>
        <svg class="size-4 shrink-0 group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
    </summary>
    <nav class="grid gap-1 border-t border-workspace-line p-2" aria-label="Setup sections">
        @foreach ($sections as $route => $label)
            <a href="{{ route($route) }}" wire:navigate class="workspace-nav-link" @if ($route === $current) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
</details>

<nav class="scrollbar-thin hidden flex-wrap items-center gap-1 overflow-x-auto border-b border-workspace-line pb-2 max-lg:no-scrollbar sm:flex" aria-label="Setup sections">
    @foreach ($sections as $route => $label)
        <a href="{{ route($route) }}" wire:navigate class="workspace-nav-link min-h-11 shrink-0 whitespace-nowrap lg:min-h-9" @if ($route === $current) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
