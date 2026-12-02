<div class="mx-auto max-w-7xl space-y-5"
    wire:poll.8s.keep-alive
    x-data="{
        online: navigator.onLine,
        refreshing: false,
        refreshFailed: false,
        async refreshBoard() {
            if (!this.online || this.refreshing) return;
            this.refreshing = true;
            try {
                await this.$wire.$refresh();
                this.refreshFailed = false;
            } catch {
                this.refreshFailed = true;
            } finally {
                this.refreshing = false;
            }
        },
    }"
    x-on:visibilitychange.document="if (!document.hidden) refreshBoard()"
    x-on:pageshow.window="if ($event.persisted && !document.hidden) refreshBoard()"
    x-on:online.window="online = true; if (!document.hidden) refreshBoard()"
    x-on:offline.window="online = false">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="workspace-title">Live Orders Control</h1>
            <p class="workspace-description">Confirm new orders, follow kitchen progress and close out service.</p>
        </div>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <div class="text-xs font-semibold text-workspace-muted">
                <p>Last updated <time class="tabular-nums" datetime="{{ $refreshedAt->toIso8601String() }}" x-on:restaurant:morphed="refreshFailed = false">{{ $refreshedAt->format('H:i:s') }}</time></p>
                <p x-cloak x-show="!online" class="mt-1 text-amber-800" role="status">Offline. Showing the last update.</p>
                <p x-cloak x-show="online && refreshFailed" class="mt-1 text-rose-700" role="status">Couldn’t refresh. Try again.</p>
            </div>
            <button type="button" class="workspace-button workspace-button--secondary text-xs" x-cloak x-on:click="refreshBoard()" x-bind:disabled="refreshing || !online">
                <span x-text="refreshing ? 'Refreshing…' : 'Refresh now'">Refresh now</span>
            </button>
        </div>
    </header>

    @if (session('status'))
        <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900">{{ session('status') }}</div>
    @endif

    <section class="grid grid-cols-2 gap-2 min-[380px]:grid-cols-3 xl:grid-cols-6" aria-label="Order status filters">
        @foreach ([
            'active' => 'Active queue',
            'pending_confirmation' => 'Needs confirmation',
            'in_kitchen' => 'In kitchen',
            'ready' => 'Ready to serve',
            'completed_today' => 'Completed today',
            'cancelled' => 'Cancelled',
        ] as $filter => $label)
            <button type="button" wire:click="$set('statusFilter', '{{ $filter }}')" aria-pressed="{{ $statusFilter === $filter ? 'true' : 'false' }}" class="grid min-h-16 min-w-0 content-between gap-1 rounded-lg border border-workspace-line bg-white px-3 py-2.5 text-left transition-colors hover:border-service/40 aria-pressed:border-service/45 aria-pressed:bg-service-soft aria-pressed:text-service-hover sm:min-h-20">
                <span class="text-xs font-semibold leading-tight wrap-anywhere">{{ $label }}</span>
                <span class="text-xl font-bold tabular-nums">{{ $counts[$filter] }}</span>
            </button>
        @endforeach
    </section>

    <section class="grid gap-3 sm:grid-cols-[1fr_12rem]" aria-label="Search and filter orders">
        <label class="relative">
            <span class="sr-only">Search orders</span>
            <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-workspace-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m16 16 4 4" /></svg>
            <input type="search" wire:model.live.debounce.250ms="search" placeholder="Order number, customer or table" class="workspace-field w-full pl-9">
        </label>
        <label><span class="sr-only">Filter order type</span><select wire:model.live="typeFilter" class="workspace-field w-full"><option value="all">All order types</option>@foreach ($types as $type)<option value="{{ $type->value }}">{{ $type->label() }}</option>@endforeach</select></label>
    </section>

    <section class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($orders as $order)
            @php
                $minutes = (int) $order->created_at->diffInMinutes(now());
                $urgency = $minutes >= 20 ? 'text-rose-800 bg-rose-50' : ($minutes >= 10 ? 'text-amber-900 bg-amber-50' : 'text-workspace-muted');
            @endphp
            <article wire:key="live-order-{{ $order->id }}" class="workspace-surface flex min-w-0 flex-col p-4">
                <header class="flex items-start justify-between gap-3 max-sm:flex-wrap">
                    <div class="min-w-0">
                        <h2 class="text-lg font-bold tracking-tight wrap-anywhere">{{ $order->order_number }}</h2>
                        <p class="mt-1 text-xs font-medium wrap-anywhere text-workspace-muted">
                            {{ $order->diningTable ? 'Table '.$order->diningTable->table_number.' — '.$order->diningTable->zone : $order->order_type->label() }}
                            @if ($order->customer_name) · {{ $order->customer_name }} @endif
                        </p>
                    </div>
                    <span class="shrink-0 rounded-full px-2.5 py-1 text-[10px] font-black ring-1 ring-inset {{ $order->status->badgeClasses() }}">{{ $order->status->label() }}</span>
                </header>
                <div class="mt-4 flex items-center justify-between border-t border-slate-200/70 pt-3">
                    <div><p class="text-xs text-workspace-muted">Elapsed</p><p class="mt-1 rounded-md px-1.5 py-0.5 text-sm font-bold tabular-nums {{ $urgency }}">{{ $minutes }} min</p></div>
                    <div class="text-right"><p class="text-xs text-workspace-muted">{{ $order->payment_status->label() }}</p><p class="mt-1 text-lg font-bold tabular-nums">RM {{ number_format((float) $order->grand_total, 2) }}</p></div>
                </div>
                <ul class="mt-3 space-y-1 text-xs text-slate-600 lg:hidden" aria-label="Item preview">
                    @foreach ($order->items->take(3) as $item)
                        <li class="break-words">{{ $item->quantity }} × {{ $item->item_name_snapshot }}</li>
                    @endforeach
                    @if ($order->items->count() > 3)
                        <li>+ {{ $order->items->count() - 3 }} more</li>
                    @endif
                </ul>
                <div class="mt-auto flex flex-wrap gap-2 pt-4">
                    <button type="button" wire:click="inspectOrder({{ $order->id }})" class="workspace-button workspace-button--secondary px-3 text-xs">Details · {{ $order->items->sum('quantity') }} {{ \Illuminate\Support\Str::plural('item', $order->items->sum('quantity')) }}</button>
                    @if ($order->status === \App\Enums\OrderStatus::PENDING_CONFIRMATION)
                        <button type="button" wire:click="confirmOrder({{ $order->id }})" wire:loading.attr="disabled" class="workspace-button workspace-button--primary px-3 text-xs">Confirm order</button>
                    @endif
                    @if ($order->status === \App\Enums\OrderStatus::READY)
                        <button type="button" wire:click="markServed({{ $order->id }})" wire:loading.attr="disabled" class="workspace-button workspace-button--primary px-3 text-xs">Mark served</button>
                    @endif
                    @if ($order->status === \App\Enums\OrderStatus::SERVED)
                        <button type="button" wire:click="markCompleted({{ $order->id }})" wire:loading.attr="disabled" class="workspace-button workspace-button--primary px-3 text-xs">Complete order</button>
                    @endif
                    @unless ($order->status->isTerminal())
                        <button type="button" wire:click="openCancelModal({{ $order->id }})" class="workspace-button px-3 text-xs text-rose-700 hover:bg-rose-50 lg:ml-auto">Cancel</button>
                    @endunless
                </div>
            </article>
        @empty
            <div class="workspace-empty col-span-full">
                <p class="font-bold text-workspace-ink">No orders in this view</p>
                <p class="mt-1">{{ $search || $typeFilter !== 'all' ? 'Try a different search or order type.' : 'Orders at this stage will appear here automatically.' }}</p>
            </div>
        @endforelse
    </section>

    @if ($inspectedOrder)
        <div x-data x-trap.noscroll="true" class="fixed inset-0 z-50 flex justify-end bg-slate-950/45" role="dialog" aria-modal="true" aria-labelledby="order-detail-title" wire:keydown.escape="closeInspection">
            <aside class="flex h-full w-full max-w-xl flex-col bg-white shadow-xl max-lg:pt-safe">
                <header class="flex items-start justify-between border-b border-slate-200 p-5">
                    <div><h2 id="order-detail-title" class="text-xl font-bold wrap-anywhere">{{ $inspectedOrder->order_number }}</h2><p class="mt-1 text-sm text-workspace-muted">{{ $inspectedOrder->status->label() }} · {{ $inspectedOrder->order_type->label() }}</p></div>
                    <button type="button" wire:click="closeInspection" class="workspace-button workspace-button--quiet min-w-10 px-2" aria-label="Close details"><x-workspace.control-icon name="close" /></button>
                </header>
                <div class="flex-1 space-y-4 overflow-y-auto p-5">
                    @foreach ($inspectedOrder->items as $item)
                        <article class="rounded-xl border border-slate-200 p-4">
                            <div class="flex justify-between gap-3"><h3 class="font-bold">{{ $item->quantity }} × {{ $item->item_name_snapshot }}</h3><span class="font-mono font-bold">RM {{ number_format((float) $item->line_total, 2) }}</span></div>
                            @foreach ($item->modifiers as $modifier)<p class="mt-1 pl-3 text-xs text-slate-500">+ {{ $modifier->modifier_name_snapshot }} (RM {{ number_format((float) $modifier->price_delta_snapshot, 2) }})</p>@endforeach
                            @if ($item->notes)<p class="mt-2 text-xs italic text-slate-600">{{ $item->notes }}</p>@endif
                            <p class="mt-2 text-[10px] font-bold uppercase text-slate-500">Kitchen: {{ ucfirst($item->kitchen_status) }}</p>
                        </article>
                    @endforeach
                    @if ($inspectedOrder->special_instructions)<div class="rounded-xl bg-amber-50 p-4 text-sm"><strong>Order note</strong><p class="mt-1">{{ $inspectedOrder->special_instructions }}</p></div>@endif
                </div>
                <footer class="border-t border-slate-200 p-5 max-lg:pb-[max(1.25rem,env(safe-area-inset-bottom))]">
                    <div class="flex justify-between text-sm text-slate-500"><span>Subtotal</span><span>RM {{ number_format((float) $inspectedOrder->subtotal, 2) }}</span></div>
                    <div class="mt-1 flex justify-between text-sm text-slate-500"><span>Service charge / SST</span><span>RM {{ number_format((float) $inspectedOrder->service_charge_amount + (float) $inspectedOrder->sst_amount, 2) }}</span></div>
                    <div class="mt-2 flex justify-between text-lg font-black"><span>Total</span><span>RM {{ number_format((float) $inspectedOrder->grand_total, 2) }}</span></div>
                </footer>
            </aside>
        </div>
    @endif

    @if ($cancellingOrderId)
        @php($cancellingOrder = \App\Models\Order::find($cancellingOrderId))
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-[60] grid place-items-center bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="cancel-order-title" wire:keydown.escape="$set('cancellingOrderId', null)">
            <form wire:submit="submitCancellation" class="workspace-dialog w-full max-w-md space-y-4 p-6">
                <div><h2 id="cancel-order-title" class="text-xl font-bold">Cancel order {{ $cancellingOrder?->order_number }}</h2><p class="mt-2 text-sm text-workspace-muted">The audit log records the reason. Staff need a manager PIN to cancel an order already in progress.</p></div>
                <label class="block text-xs font-bold">Reason<textarea wire:model="cancellationReason" maxlength="255" rows="3" required class="mt-1 w-full rounded-xl border border-slate-200 p-3 text-sm"></textarea></label>
                @if (! auth()->user()->isManagement())
                    <label class="block text-xs font-bold">Manager PIN <input type="password" inputmode="numeric" maxlength="6" wire:model="managerPin" class="mt-1 min-h-11 w-full rounded-xl border border-slate-200 px-3"></label>
                @endif
                @error('cancellationReason')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
                @error('managerPin')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
                @error('status')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
                <footer class="flex flex-wrap justify-end gap-2"><button type="button" wire:click="$set('cancellingOrderId', null)" class="workspace-button workspace-button--secondary">Keep order</button><button type="submit" class="workspace-button workspace-button--destructive">Confirm cancellation</button></footer>
            </form>
        </div>
    @endif
</div>
