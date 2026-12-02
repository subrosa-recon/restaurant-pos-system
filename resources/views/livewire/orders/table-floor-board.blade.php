<div class="mx-auto max-w-7xl space-y-5" wire:poll.10s>
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="workspace-title">Table Floor & Service</h1>
            <p class="workspace-description">See which tables are occupied, start an order or transfer an open ticket.</p>
        </div>
        <span class="inline-flex shrink-0 items-center gap-2 text-xs font-semibold text-workspace-muted"><span class="size-2 rounded-full bg-emerald-600" aria-hidden="true"></span>Updates every 10 seconds</span>
    </header>

    @if (session('status'))
        <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900">{{ session('status') }}</div>
    @endif

    <section class="grid gap-3 min-[360px]:grid-cols-2" aria-label="Filter tables">
        <label><span class="sr-only">Filter zone</span><select wire:model.live="zoneFilter" class="workspace-field w-full"><option value="all">All zones</option>@foreach ($zones as $zone)<option value="{{ $zone }}">{{ $zone }}</option>@endforeach</select></label>
        <label><span class="sr-only">Filter table status</span><select wire:model.live="statusFilter" class="workspace-field w-full"><option value="all">All table states</option><option value="available">Available</option><option value="occupied">Occupied</option><option value="maintenance">Maintenance</option></select></label>
    </section>

    @forelse ($tableGroups as $zone => $tables)
        <section wire:key="zone-{{ md5($zone) }}" class="space-y-3">
            <header class="flex items-center gap-3"><h2 class="text-base font-bold">{{ $zone }}</h2><span class="h-px flex-1 bg-workspace-line" aria-hidden="true"></span><span class="shrink-0 text-xs text-workspace-muted">{{ $tables->count() }} {{ \Illuminate\Support\Str::plural('table', $tables->count()) }}</span></header>
            <div class="grid gap-3 min-[360px]:grid-cols-2 md:grid-cols-3 lg:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                @foreach ($tables as $table)
                    @php
                        $isOccupied = $table->orders->isNotEmpty();
                    @endphp
                    <article wire:key="floor-table-{{ $table->id }}" class="workspace-surface flex min-w-0 flex-col">
                        <header class="flex flex-wrap items-start justify-between gap-2 border-b border-workspace-line p-3 lg:p-4">
                            <div><h3 class="text-lg font-bold wrap-anywhere">{{ $table->table_number }}</h3><p class="text-xs text-workspace-muted">{{ $table->capacity }} seats</p></div>
                            <span class="rounded-md px-2 py-1 text-xs font-semibold {{ $table->status === 'maintenance' ? 'bg-workspace text-workspace-muted' : ($isOccupied ? 'bg-amber-50 text-amber-900' : 'bg-emerald-50 text-emerald-800') }}">{{ $table->status === 'maintenance' ? 'Maintenance' : ($isOccupied ? 'Occupied' : 'Available') }}</span>
                        </header>

                        <div class="flex flex-1 flex-col gap-3 p-3 lg:p-4">
                            @if ($isOccupied)
                                @foreach ($table->orders as $order)
                                    <div wire:key="floor-order-{{ $order->id }}" class="rounded-lg bg-workspace p-3">
                                        <div class="flex flex-col items-start justify-between gap-2 lg:flex-row">
                                            <div class="min-w-0"><p class="font-mono text-xs font-black text-slate-900 max-lg:break-all">{{ $order->order_number }}</p><p class="mt-1 text-[10px] text-slate-500">{{ $order->status->label() }} · {{ $order->created_at?->diffForHumans() }}</p></div>
                                            <span class="font-mono text-sm font-black">RM {{ number_format((float) $order->grand_total, 2) }}</span>
                                        </div>
                                        <div class="mt-2 flex flex-wrap items-center justify-between text-[10px] text-slate-500 lg:flex-nowrap"><span>{{ $order->items->sum('quantity') }} items · {{ $order->creator?->name ?? 'Guest' }}</span><span>{{ $order->payment_status->label() }}</span></div>
                                        @if ($order->status->isTerminal() === false)
                                            <button type="button" wire:click="openTransferModal({{ $order->id }})" class="mt-2 min-h-9 rounded-lg border border-slate-200 px-3 text-[10px] font-black text-slate-700 hover:bg-slate-50">Transfer order</button>
                                        @endif
                                    </div>
                                @endforeach
                            @else
                                <p class="text-sm text-workspace-muted">{{ $table->status === 'maintenance' ? 'Not taking orders.' : 'No active orders.' }}</p>
                            @endif
                            <div class="mt-auto flex flex-wrap gap-2">
                                @if ($table->status !== 'maintenance')
                                    <button type="button" wire:click="openWaiterOrderModal({{ $table->id }})" class="workspace-button workspace-button--primary flex-1 px-2 text-xs">{{ $isOccupied ? 'Add order' : 'Start order' }}</button>
                                @endif
                                @if (! $isOccupied && $table->status !== 'maintenance')
                                    <button type="button" wire:click="clearTable({{ $table->id }})" wire:loading.attr="disabled" class="workspace-button workspace-button--quiet px-2 text-xs">Clear</button>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <div class="workspace-empty"><p class="font-semibold text-workspace-ink">No tables match</p><p class="mt-1">Try a different zone or table status.</p></div>
    @endforelse

    @if ($waiterTableId)
        @php($waiterTable = \App\Models\DiningTable::find($waiterTableId))
        <div x-data x-trap.noscroll="! $wire.customizingItemId" class="fixed inset-0 z-50 grid items-end justify-items-center bg-slate-950/45 sm:place-items-center sm:p-6" role="dialog" aria-modal="true" aria-labelledby="waiter-order-title" wire:keydown.escape="closeWaiterModal">
            <section class="flex max-h-[90dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl lg:max-h-[94vh] lg:max-w-5xl">
                <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 p-4 sm:p-5">
                    <div><h2 id="waiter-order-title" class="text-xl font-bold">Order for table {{ $waiterTable?->table_number }}</h2><p class="mt-1 text-xs text-workspace-muted">{{ $waiterTable?->zone }}</p></div>
                    <button type="button" wire:click="closeWaiterModal" class="workspace-button workspace-button--quiet min-w-10 px-2" aria-label="Close order pad"><x-workspace.control-icon name="close" /></button>
                </header>
                <nav class="flex shrink-0 gap-2 border-b border-slate-200 px-4 py-2 lg:hidden" aria-label="Waiter order sections">
                    <button type="button" class="workspace-button workspace-button--secondary flex-1" @click="$refs.waiterMenu.scrollIntoView({block: 'start'})">Menu</button>
                    <button type="button" class="workspace-button workspace-button--secondary flex-1" @click="$refs.waiterCart.scrollIntoView({block: 'start'})">Current order ({{ array_sum(array_column($cart, 'quantity')) }})</button>
                </nav>
                <div class="grid min-h-0 flex-1 grid-cols-1 overflow-y-auto max-lg:auto-rows-max max-lg:overscroll-contain lg:grid-cols-[1fr_340px] lg:overflow-visible">
                    <div x-ref="waiterMenu" class="min-h-0 p-4 lg:overflow-y-auto">
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                            @foreach ($menuItems as $item)
                                <button type="button" wire:key="waiter-menu-{{ $item->id }}" wire:click="customizeItem({{ $item->id }})" class="flex min-h-24 flex-col justify-between rounded-xl border border-slate-200 p-3 text-left transition hover:border-emerald-400 hover:bg-emerald-50">
                                    <span class="text-xs font-black text-slate-900">{{ $item->name }}</span>
                                    <span class="mt-2 flex w-full justify-between text-[10px] text-slate-500 max-lg:flex-wrap max-lg:gap-1"><span>{{ $item->category?->name }}</span><strong class="font-mono text-emerald-700">RM {{ number_format((float) $item->price, 2) }}</strong></span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                    <aside x-ref="waiterCart" class="flex min-h-0 flex-col border-t border-slate-200 bg-slate-50 lg:border-l lg:border-t-0">
                        <div class="scrollbar-thin min-h-0 flex-1 space-y-2 p-4 lg:overflow-y-auto">
                            <h3 class="text-xs font-black uppercase tracking-widest text-slate-600">Current order · {{ $cart ? array_sum(array_column($cart, 'quantity')) : 0 }} items</h3>
                            @forelse ($cart as $key => $line)
                                <article wire:key="waiter-line-{{ $key }}" class="rounded-xl border border-slate-200 bg-white p-3">
                                    <div class="flex items-start justify-between gap-2"><p class="text-sm font-semibold">{{ $line['quantity'] }} × {{ $line['name'] }}</p><button type="button" wire:click="removeWaiterCartLine('{{ $key }}')" class="workspace-button workspace-button--danger shrink-0 px-2" aria-label="Remove {{ $line['name'] }}"><x-workspace.control-icon name="close" /></button></div>
                                    @foreach ($line['modifiers'] as $modifier)<p class="mt-1 pl-2 text-[10px] text-slate-500">+ {{ $modifier['name'] }}</p>@endforeach
                                    @if ($line['notes'])<p class="mt-1 text-[10px] italic text-slate-500">{{ $line['notes'] }}</p>@endif
                                </article>
                            @empty
                                <p class="py-8 text-center text-xs text-slate-400">Choose dishes from the menu.</p>
                            @endforelse
                        </div>
                        <div class="space-y-3 border-t border-slate-200 p-4 max-lg:pb-safe">
                            <label class="block text-[10px] font-bold text-slate-600">Order note<textarea wire:model="specialInstructions" maxlength="500" rows="2" class="mt-1 w-full rounded-lg border border-slate-200 bg-white p-2 text-xs"></textarea></label>
                            <button type="button" wire:click="submitWaiterOrder" @disabled(! $cart) class="workspace-button workspace-button--primary min-h-12 w-full">Send to kitchen</button>
                        </div>
                    </aside>
                </div>
            </section>
        </div>
    @endif

    @if ($editingItem)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-[60] grid place-items-center bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="waiter-item-title" wire:keydown.escape="$set('customizingItemId', null)">
            <section class="workspace-dialog w-full max-w-lg p-5">
                <header class="flex items-start justify-between gap-3"><div><h2 id="waiter-item-title" class="text-lg font-bold wrap-anywhere">{{ $editingItem->name }}</h2><p class="text-xs text-workspace-muted">RM {{ number_format((float) $editingItem->price, 2) }} base price</p></div><button type="button" wire:click="$set('customizingItemId', null)" class="workspace-button workspace-button--quiet min-w-10 px-2" aria-label="Close customization"><x-workspace.control-icon name="close" /></button></header>
                @foreach ($editingItem->modifiers->groupBy('group_name') as $groupName => $modifiers)
                    <fieldset class="mt-4"><legend class="mb-2 text-xs font-black">{{ $groupName }}</legend><div class="space-y-2">@foreach ($modifiers as $modifier)<label class="flex min-h-11 items-center gap-2 rounded-lg border border-slate-200 px-3"><input type="checkbox" value="{{ $modifier->id }}" wire:click="toggleModifier({{ $modifier->id }})" @checked(in_array($modifier->id, $selectedModifiers)) class="size-4 rounded"><span class="flex-1 text-xs font-semibold">{{ $modifier->name }}</span><span class="text-xs">+ RM {{ number_format((float) $modifier->price_delta, 2) }}</span></label>@endforeach</div></fieldset>
                @endforeach
                @error('selectedModifiers')<p class="mt-2 text-xs text-rose-700">{{ $message }}</p>@enderror
                <div class="mt-4 grid grid-cols-2 gap-3"><label class="text-xs font-bold">Quantity<input type="number" min="1" max="99" wire:model="quantity" class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3"></label><label class="text-xs font-bold">Kitchen note<input maxlength="255" wire:model="itemNotes" placeholder="No onions…" class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3"></label></div>
                <button type="button" wire:click="addItemToWaiterCart" wire:loading.attr="disabled" class="workspace-button workspace-button--primary mt-4 min-h-11 w-full">Add to table order</button>
            </section>
        </div>
    @endif

    @if ($transferringOrderId)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="transfer-title" wire:keydown.escape="$set('transferringOrderId', null)">
            <section class="workspace-dialog w-full max-w-md p-6">
                <h2 id="transfer-title" class="text-xl font-bold">Transfer {{ $transferOrder?->order_number }}</h2>
                <label class="mt-4 block text-xs font-bold">Transfer to<select wire:model="targetTableId" class="mt-1 min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3"><option value="">Select target table…</option>@foreach ($transferTargets as $target)<option value="{{ $target->id }}">{{ $target->table_number }} — {{ $target->zone }} ({{ $target->status }})</option>@endforeach</select></label>
                @error('targetTableId')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                <div class="mt-5 flex justify-end gap-2"><button type="button" wire:click="$set('transferringOrderId', null)" class="workspace-button workspace-button--quiet">Cancel</button><button type="button" wire:click="submitTransfer" wire:loading.attr="disabled" class="workspace-button workspace-button--primary">Transfer order</button></div>
            </section>
        </div>
    @endif
</div>
