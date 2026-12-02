<div class="space-y-5" wire:poll.5s="refreshTickets">
    <header class="flex min-w-0 flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <h1 class="workspace-title">Kitchen Display System</h1>
            <p class="workspace-description">Prepare confirmed orders and mark them ready for service.</p>
        </div>
        <div class="scrollbar-thin flex min-w-0 flex-wrap items-center gap-2 overflow-x-auto p-1 lg:justify-end lg:overflow-visible" role="group" aria-label="Kitchen stations">
            @foreach ($stationOptions as $key => $label)
                <button type="button" wire:click="$set('stationFilter', '{{ $key }}')" aria-pressed="{{ $stationFilter === $key ? 'true' : 'false' }}" class="workspace-filter min-h-11">{{ $label }}</button>
            @endforeach
            <button type="button" wire:click="$set('showRecallDrawer', true)" class="workspace-button workspace-button--secondary min-h-11 shrink-0">Recall ready <span class="rounded-md bg-workspace px-1.5 py-0.5 text-xs tabular-nums">{{ $recentlyBumped->count() }}</span></button>
        </div>
    </header>

    <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-3 2xl:grid-cols-4">
        @forelse ($tickets as $ticket)
            @php
                $order = $ticket['order'];
                $items = $ticket['items'];
                $elapsed = (int) ($order->confirmed_at ?? $order->created_at)->diffInMinutes(now());
                $sla = $elapsed >= config('restaurant.kds.age_critical_minutes', 20)
                    ? 'kds-card--critical'
                    : ($elapsed >= config('restaurant.kds.age_warning_minutes', 10) ? 'kds-card--warning' : 'kds-card--fresh');
                $ageClass = $elapsed >= config('restaurant.kds.age_critical_minutes', 20)
                    ? 'kds-age--critical'
                    : ($elapsed >= config('restaurant.kds.age_warning_minutes', 10) ? 'kds-age--warning' : 'kds-age--fresh');
            @endphp
            <article wire:key="kds-ticket-{{ $order->id }}" class="kds-card {{ $sla }}">
                <header class="kds-ticket-header">
                    <div class="min-w-0">
                        <p class="kds-ticket-number">{{ $order->order_number }}</p>
                        <p class="kds-ticket-meta">{{ $order->diningTable ? 'Table '.$order->diningTable->table_number.' · '.$order->diningTable->zone : $order->order_type->label() }}</p>
                    </div>
                    <span class="kds-age-badge {{ $ageClass }}" aria-label="{{ $elapsed }} minutes elapsed">{{ $elapsed }} min</span>
                </header>

                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-workspace-line px-4 py-2">
                    <span class="text-sm font-semibold">{{ $order->status->label() }}</span>
                    <span class="text-xs text-workspace-muted">{{ $items->sum('quantity') }} {{ \Illuminate\Support\Str::plural('item', $items->sum('quantity')) }} · {{ $order->created_at?->format('g:i A') }}</span>
                </div>

                <div class="lg:max-h-[55vh] lg:overflow-y-auto">
                    @foreach ($items as $item)
                        @php
                            $itemReady = $item->kitchen_status === 'ready';
                            $itemPreparing = $item->kitchen_status === 'preparing';
                        @endphp
                        <button type="button" wire:key="kds-item-{{ $item->id }}" wire:click="toggleItem({{ $item->id }})" wire:loading.attr="disabled" class="kds-ticket-item w-full text-left transition-colors disabled:opacity-55 max-lg:items-center max-lg:px-3">
                            <span class="kds-ticket-qty">{{ $item->quantity }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-start justify-between gap-2">
                                    <span class="min-w-0 text-base font-bold leading-snug wrap-anywhere {{ $itemReady ? 'text-workspace-muted line-through' : '' }}">{{ $item->item_name_snapshot }}</span>
                                    <span class="shrink-0 rounded-md px-1.5 py-0.5 text-xs font-semibold capitalize {{ $itemReady ? 'bg-emerald-50 text-emerald-800' : ($itemPreparing ? 'bg-amber-50 text-amber-900' : 'bg-workspace text-workspace-muted') }}">{{ $item->kitchen_status }}</span>
                                </span>
                                @foreach ($item->modifiers as $modifier)
                                    <span class="mt-1 block text-sm font-medium text-workspace-muted">+ {{ $modifier->modifier_name_snapshot }}</span>
                                @endforeach
                                @if ($item->notes)<span class="mt-1 block rounded-md bg-amber-50 px-2 py-1 text-sm font-semibold wrap-anywhere text-amber-900">Note: {{ $item->notes }}</span>@endif
                            </span>
                        </button>
                    @endforeach
                </div>

                <footer class="mt-auto border-t border-workspace-line p-3">
                    @if ($order->status === \App\Enums\OrderStatus::CONFIRMED)
                        <button type="button" wire:click="startTicket({{ $order->id }})" wire:loading.attr="disabled" class="workspace-button workspace-button--primary touch-large min-h-12 w-full">Start preparing</button>
                    @elseif ($order->status === \App\Enums\OrderStatus::PREPARING)
                        <button type="button" wire:click="bumpTicket({{ $order->id }})" wire:loading.attr="disabled" class="workspace-button workspace-button--primary touch-large min-h-12 w-full">Mark ready</button>
                    @else
                        <div class="flex min-h-12 items-center justify-center rounded-lg bg-emerald-50 text-sm font-semibold text-emerald-800">Ready · Awaiting service</div>
                    @endif
                </footer>
            </article>
        @empty
            <div class="workspace-empty col-span-full">
                <p class="text-base font-bold text-workspace-ink">All clear</p>
                <p class="mt-1">No active tickets for {{ $stationFilter === 'all' ? 'all stations' : $stationLabel }}. Confirmed orders appear here automatically.</p>
            </div>
        @endforelse
    </section>

    @if ($showRecallDrawer)
        <div x-data x-trap.noscroll="true" class="fixed inset-0 z-50 flex justify-end bg-slate-950/45" role="dialog" aria-modal="true" aria-labelledby="recall-title" wire:keydown.escape="$set('showRecallDrawer', false)">
            <aside class="flex h-full w-full max-w-lg flex-col border-l border-workspace-line bg-white shadow-xl max-lg:pt-safe max-lg:pb-safe">
                <header class="flex items-center justify-between border-b border-workspace-line p-5">
                    <h2 id="recall-title" class="text-xl font-bold">Recall ready tickets</h2>
                    <button type="button" wire:click="$set('showRecallDrawer', false)" class="workspace-button workspace-button--quiet min-w-10 px-2" aria-label="Close recall drawer"><x-workspace.control-icon name="close" /></button>
                </header>
                <div class="flex-1 space-y-3 overflow-y-auto p-4">
                    @forelse ($recentlyBumped as $ticket)
                        @php($order = $ticket['order'])
                        <article wire:key="recall-{{ $order->id }}" class="workspace-surface p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3"><div><p class="font-bold wrap-anywhere">{{ $order->order_number }}</p><p class="mt-1 text-xs text-workspace-muted">{{ $order->diningTable ? 'Table '.$order->diningTable->table_number : $order->order_type->label() }} · {{ $order->prepared_at?->diffForHumans() }}</p></div><button type="button" wire:click="recallTicket({{ $order->id }})" wire:loading.attr="disabled" class="workspace-button workspace-button--secondary touch-large">Recall to prep</button></div>
                            <ul class="mt-3 space-y-1">@foreach ($ticket['items'] as $item)<li class="text-sm text-workspace-muted">{{ $item->quantity }} × {{ $item->item_name_snapshot }}</li>@endforeach</ul>
                        </article>
                    @empty
                        <p class="workspace-empty">No recently bumped tickets to recall.</p>
                    @endforelse
                </div>
            </aside>
        </div>
    @endif
</div>
