<div class="mx-auto max-w-7xl space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="workspace-title">Restaurant configuration hub</h1>
            <p class="workspace-description">
                Keep the menu, floor plan, promos and tax rules ready before service begins.
            </p>
        </div>
        <a href="{{ route('setup.menu-items') }}" wire:navigate class="workspace-button workspace-button--primary shrink-0">
            Manage menu items
        </a>
    </header>

    <x-setup.nav-tabs current="setup.index" />

    <section class="workspace-surface" aria-labelledby="setup-summary-title">
        <h2 id="setup-summary-title" class="border-b border-workspace-line px-5 py-4 text-base font-bold">Service setup</h2>
        <div class="grid gap-px overflow-hidden rounded-b-xl bg-workspace-line sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['setup.categories', 'Active categories', $metrics['activeCategories'], 'Menu sections'],
                ['setup.menu-items', 'Available items', $metrics['availableItems'], $metrics['totalItems'].' items on record'],
                ['setup.tables', 'Configured tables', $metrics['activeTables'], $metrics['totalTables'].' tables with QR tokens'],
                ['setup.promos', 'Active promo codes', $metrics['activePromos'], 'For use at checkout'],
            ] as [$route, $label, $count, $description])
                <a href="{{ route($route) }}" wire:navigate class="group flex items-center justify-between gap-3 bg-white p-5 transition-colors hover:bg-service-soft/45 focus-visible:-outline-offset-3">
                    <span>
                        <span class="block text-sm font-semibold group-hover:text-service">{{ $label }}</span>
                        <span class="mt-1 block text-xs text-workspace-muted">{{ $description }}</span>
                    </span>
                    <span class="text-2xl font-bold tabular-nums">{{ $count }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-[1.15fr_0.85fr]">
        <section class="workspace-surface p-5 sm:p-6">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold tracking-tight">Tax & service rules</h2>
                    <p class="mt-1 text-sm text-workspace-muted">Applied to every POS and customer order.</p>
                </div>
                <a href="{{ route('setup.settings') }}" wire:navigate class="workspace-button workspace-button--secondary shrink-0 px-2.5 text-xs">Edit settings</a>
            </div>

            <dl class="mt-3 divide-y divide-workspace-line">
                <div class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <dt class="text-sm font-semibold">SST</dt>
                    <dd class="flex items-baseline gap-2">
                        <span class="font-bold tabular-nums">{{ number_format($sstRate * 100, 2) }}%</span>
                        <span @class(['rounded-full px-2 py-0.5 text-[10px] font-bold', 'bg-emerald-100 text-emerald-800' => $sstEnabled, 'bg-slate-200 text-slate-600' => ! $sstEnabled])>{{ $sstEnabled ? 'Enabled' : 'Disabled' }}</span>
                    </dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <dt class="text-sm font-semibold">Service charge</dt>
                    <dd class="flex items-baseline gap-2">
                        <span class="font-bold tabular-nums">{{ number_format($serviceChargeRate * 100, 2) }}%</span>
                        <span @class(['rounded-full px-2 py-0.5 text-[10px] font-bold', 'bg-emerald-100 text-emerald-800' => $serviceChargeEnabled, 'bg-slate-200 text-slate-600' => ! $serviceChargeEnabled])>{{ $serviceChargeEnabled ? 'Enabled' : 'Disabled' }}</span>
                    </dd>
                </div>
                <div class="py-3">
                    <dt class="text-sm font-semibold">5-sen cash rounding</dt>
                    <dd class="mt-1 text-sm text-workspace-muted">
                        {{ $cashRoundingEnabled ? 'Cash totals round to the nearest 5 sen.' : 'Cash totals are charged to the exact sen.' }}
                    </dd>
                </div>
            </dl>
        </section>

        <section class="workspace-surface p-5 sm:p-6">
            <h2 class="text-lg font-bold tracking-tight">Quick actions</h2>

            <div class="mt-3 divide-y divide-workspace-line">
                @foreach ([
                    ['label' => 'Manage menu categories', 'description' => 'Sort and rename menu sections.', 'route' => 'setup.categories'],
                    ['label' => 'Build a menu item', 'description' => 'Prices, photo, modifiers and recipe.', 'route' => 'setup.menu-items'],
                    ['label' => 'Configure dining tables', 'description' => 'Zones, capacity and printable QR codes.', 'route' => 'setup.tables'],
                    ['label' => 'Create a promo code', 'description' => 'Percentage or fixed MYR discounts.', 'route' => 'setup.promos'],
                ] as $action)
                    <a href="{{ route($action['route']) }}" wire:navigate class="group flex items-center justify-between gap-3 py-3 transition-colors hover:text-service">
                        <span>
                            <span class="block text-sm font-semibold">{{ $action['label'] }}</span>
                            <span class="block text-xs text-workspace-muted">{{ $action['description'] }}</span>
                        </span>
                        <svg class="size-4 shrink-0 text-workspace-muted group-hover:text-service" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" /></svg>
                    </a>
                @endforeach
            </div>
        </section>
    </div>
</div>
