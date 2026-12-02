<div class="flex min-h-0 w-full min-w-0 flex-col lg:h-full lg:flex-row lg:overflow-hidden"
    x-data="{ mobilePane: 'catalog', showPane(pane) { this.mobilePane = pane; if (matchMedia('(width < 64rem)').matches) window.scrollTo(0, 0) } }">
    <nav class="sticky top-0 z-20 grid grid-cols-3 gap-1.5 border-b border-workspace-line bg-white px-3 py-2 lg:hidden" aria-label="POS workspace">
        <button type="button" @click="showPane('catalog')" wire:click="$set('workspaceTab', 'menu')" :aria-pressed="mobilePane === 'catalog' && $wire.workspaceTab === 'menu'" class="workspace-filter min-w-0 px-1 text-xs">Menu</button>
        <button type="button" @click="showPane('catalog')" wire:click="$set('workspaceTab', 'orders')" :aria-pressed="mobilePane === 'catalog' && $wire.workspaceTab === 'orders'" class="workspace-filter min-w-0 px-1 text-xs">Open Orders ({{ $openOrders->count() }})</button>
        <button type="button" @click="showPane('ticket')" :aria-pressed="mobilePane === 'ticket'" class="workspace-filter min-w-0 px-1 text-xs">Ticket ({{ $activeOrder?->items->count() ?? count($cart) }})</button>
    </nav>

    <section class="flex min-w-0 flex-1 flex-col lg:overflow-hidden" :class="mobilePane === 'ticket' ? 'max-lg:hidden' : ''" aria-label="Menu and open orders">
        <div class="flex shrink-0 flex-wrap items-center gap-2 border-b border-workspace-line bg-white px-3 py-3 sm:px-5 lg:flex-nowrap">
            <button type="button" wire:click="$set('workspaceTab', 'menu')" aria-pressed="{{ $workspaceTab === 'menu' ? 'true' : 'false' }}" class="workspace-filter hidden lg:inline-flex">Menu catalog</button>
            <button type="button" wire:click="$set('workspaceTab', 'orders')" aria-pressed="{{ $workspaceTab === 'orders' ? 'true' : 'false' }}" class="workspace-filter hidden lg:inline-flex">Open orders <span class="tabular-nums">{{ $openOrders->count() }}</span></button>
            @if ($shift)
                <div class="ml-auto min-w-0 text-right max-sm:hidden lg:max-xl:hidden">
                    <p class="truncate text-xs font-semibold">Shift #{{ $shift->id }} · {{ $shift->opener?->name }}</p>
                    <p class="text-xs text-workspace-muted">Opened {{ $shift->opened_at?->format('g:i A') }}</p>
                </div>
                <button type="button" wire:click="showCloseShift" class="workspace-button workspace-button--secondary ml-auto text-xs">Close shift / Z-report</button>
            @else
                <button type="button" wire:click="$set('showShiftModal', true)" class="workspace-button workspace-button--primary ml-auto text-xs">Open Cash Drawer Shift</button>
            @endif
        </div>

        @if ($workspaceTab === 'menu')
            <div class="flex shrink-0 flex-col gap-3 p-3 pb-2 sm:px-5 sm:pt-5">
                <label class="relative">
                    <span class="sr-only">Search the menu</span>
                    <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-workspace-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 5 5" stroke-linecap="round" /></svg>
                    <input type="search" wire:model.live.debounce.200ms="search" placeholder="Search dish or SKU…" class="workspace-field w-full pl-9">
                </label>
                <div class="scrollbar-thin flex gap-2 overflow-x-auto p-1" role="group" aria-label="Menu categories">
                    <button type="button" wire:click="$set('categoryId', null)" aria-pressed="{{ $categoryId === null ? 'true' : 'false' }}" class="workspace-filter text-xs">All dishes</button>
                    @foreach ($categories as $category)
                        <button type="button" wire:key="pos-category-{{ $category->id }}" wire:click="$set('categoryId', {{ $category->id }})" aria-pressed="{{ $categoryId === $category->id ? 'true' : 'false' }}" class="workspace-filter text-xs">{{ $category->name }}</button>
                    @endforeach
                </div>
            </div>
            <div class="scrollbar-thin min-h-0 flex-1 overflow-y-auto p-3 sm:px-5">
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
                    @forelse ($items as $item)
                        <button type="button" wire:key="pos-item-{{ $item->id }}" wire:click="addItem({{ $item->id }})" wire:loading.attr="disabled" class="pos-tile min-h-28 disabled:opacity-55">
                            <span class="pos-tile-badge">{{ $item->category?->name }}</span>
                            <span class="pos-tile-name">{{ $item->name }}</span>
                            <span class="pos-tile-price">RM {{ number_format((float) $item->price, 2) }}</span>
                        </button>
                    @empty
                        <div class="workspace-empty col-span-full"><p class="font-semibold text-workspace-ink">No dishes match.</p><p class="mt-1">Try another search or select a different category.</p></div>
                    @endforelse
                </div>
            </div>
        @else
            <div class="scrollbar-thin min-h-0 flex-1 space-y-2 overflow-y-auto p-3 sm:p-5" wire:poll.10s>
                @forelse ($openOrders as $order)
                    <button type="button" wire:key="pos-open-order-{{ $order->id }}" wire:click="loadOrder({{ $order->id }})" @click="if (matchMedia('(width < 64rem)').matches) showPane('ticket')" class="workspace-surface flex min-h-20 w-full items-center justify-between gap-4 p-4 text-left transition-colors hover:border-service/40">
                        <span class="min-w-0">
                            <span class="block text-sm font-bold break-all">{{ $order->order_number }}</span>
                            <span class="mt-1 block break-words text-xs text-workspace-muted">{{ $order->diningTable ? 'Table '.$order->diningTable->table_number : 'Takeaway'.($order->customer_name ? ' / '.$order->customer_name : '') }} · {{ $order->status->label() }} · {{ $order->created_at?->diffForHumans() }}</span>
                        </span>
                        <span class="shrink-0 text-right">
                            <span class="block font-bold tabular-nums">RM {{ number_format((float) $order->grand_total, 2) }}</span>
                            <span class="text-xs font-semibold text-amber-800">{{ $order->payment_status->label() }}</span>
                        </span>
                    </button>
                @empty
                    <p class="workspace-empty">No unpaid orders. Orders waiting for payment will appear here.</p>
                @endforelse
            </div>
        @endif
    </section>

    <aside class="pos-cart-panel flex min-h-0" :class="mobilePane === 'ticket' ? '' : 'max-lg:hidden'" aria-label="Current ticket">
        @if ($settledOrder)
            <div class="flex min-h-0 flex-1 flex-col p-4">
                <div class="mb-4 rounded-xl bg-emerald-50 p-4" role="status">
                    <h2 class="text-lg font-bold">{{ $settledOrder->order_number }}</h2>
                    <p class="mt-1 text-sm font-semibold text-emerald-800">Payment complete · {{ $settledOrder->payment_status->label() }}</p>
                </div>
                <div class="scrollbar-thin min-h-0 flex-1 space-y-3 overflow-y-auto">
                    @foreach ($settledOrder->items as $item)
                        <div class="border-b border-workspace-line pb-3">
                            <div class="flex justify-between gap-3 text-sm"><span class="min-w-0 font-semibold wrap-anywhere">{{ $item->quantity }} × {{ $item->item_name_snapshot }}</span><span class="shrink-0 tabular-nums">RM {{ number_format((float) $item->line_total, 2) }}</span></div>
                            @foreach ($item->modifiers as $modifier)<p class="mt-1 pl-4 text-xs text-workspace-muted">+ {{ $modifier->modifier_name_snapshot }}</p>@endforeach
                            @if ($item->notes)<p class="mt-1 pl-4 text-xs text-workspace-muted">{{ $item->notes }}</p>@endif
                        </div>
                    @endforeach
                </div>
                <div class="space-y-3 border-t border-workspace-line pt-4">
                    <div class="flex justify-between text-xl font-bold tabular-nums"><span>Total</span><span>RM {{ number_format((float) $settledOrder->grand_total, 2) }}</span></div>
                    <a href="{{ $printReceiptUrl }}" target="_blank" rel="noopener" class="workspace-button workspace-button--secondary min-h-12 w-full">Print 80mm receipt</a>
                    <button type="button" wire:click="requestVoid" class="workspace-button workspace-button--danger w-full">Void or refund order</button>
                    <button type="button" wire:click="clearTicket" class="workspace-button workspace-button--primary min-h-12 w-full">New order</button>
                </div>
            </div>
        @elseif ($activeOrder)
            <div class="flex min-h-0 flex-1 flex-col p-4">
                <header class="flex items-start justify-between gap-3">
                    <div class="min-w-0"><h2 class="text-lg font-bold wrap-anywhere">{{ $activeOrder->order_number }}</h2><p class="mt-1 text-xs text-workspace-muted">{{ $activeOrder->diningTable ? 'Table '.$activeOrder->diningTable->table_number : 'Takeaway'.($activeOrder->customer_name ? ' / '.$activeOrder->customer_name : '') }}</p></div>
                    <button type="button" wire:click="clearTicket" class="workspace-button workspace-button--quiet shrink-0">New ticket</button>
                </header>
                <div class="scrollbar-thin mt-4 min-h-0 flex-1 space-y-3 overflow-y-auto">
                    @foreach ($activeOrder->items as $item)
                        <div class="border-b border-workspace-line pb-3">
                            <div class="flex justify-between gap-3 text-sm"><span class="min-w-0 font-semibold wrap-anywhere">{{ $item->quantity }} × {{ $item->item_name_snapshot }}</span><span class="shrink-0 tabular-nums">RM {{ number_format((float) $item->line_total, 2) }}</span></div>
                            @foreach ($item->modifiers as $modifier)<p class="mt-1 pl-4 text-xs text-workspace-muted">+ {{ $modifier->modifier_name_snapshot }}</p>@endforeach
                            @if ($item->notes)<p class="mt-1 pl-4 text-xs text-workspace-muted">{{ $item->notes }}</p>@endif
                        </div>
                    @endforeach
                </div>
                <div class="flex gap-2 border-t border-workspace-line py-3">
                    <input wire:model="promoCode" aria-label="Promo code" placeholder="Promo code" class="workspace-field flex-1">
                    <button type="button" wire:click="applyPromo" class="workspace-button workspace-button--secondary">Apply</button>
                </div>
                @error('promoCode')<p class="mb-2 text-xs text-rose-700" role="alert">{{ $message }}</p>@enderror
                <div class="space-y-2 border-t border-workspace-line py-3 text-xs text-workspace-muted tabular-nums">
                    <div class="flex justify-between"><span>Subtotal</span><span>RM {{ number_format($pricing['subtotal'], 2) }}</span></div>
                    <div class="flex justify-between"><span>Promo discount</span><span>− RM {{ number_format($pricing['discount_amount'], 2) }}</span></div>
                    <div class="flex justify-between"><span>Service charge</span><span>RM {{ number_format($pricing['service_charge_amount'], 2) }}</span></div>
                    <div class="flex justify-between"><span>SST</span><span>RM {{ number_format($pricing['sst_amount'], 2) }}</span></div>
                    <div class="flex justify-between text-base font-bold text-workspace-ink"><span>Balance due</span><span>RM {{ number_format($this->balanceDue(), 2) }}</span></div>
                </div>
                <button type="button" wire:click="beginExistingPayment" wire:loading.attr="disabled" class="pos-pay-btn min-h-12">Collect payment</button>
                <button type="button" wire:click="requestVoid" class="workspace-button workspace-button--danger mt-2">Void or refund order</button>
            </div>
        @else
            <div class="flex min-h-0 flex-1 flex-col p-4">
                <header class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-bold tracking-tight">New Walk-In Ticket</h2>
                    @if ($cart)<button type="button" wire:click="clearTicket" class="workspace-button workspace-button--quiet">Clear</button>@endif
                </header>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <button type="button" wire:click="$set('orderType', 'dine_in')" aria-pressed="{{ $orderType === 'dine_in' ? 'true' : 'false' }}" class="workspace-filter">Dine-in</button>
                    <button type="button" wire:click="$set('orderType', 'takeaway')" aria-pressed="{{ $orderType === 'takeaway' ? 'true' : 'false' }}" class="workspace-filter">Takeaway</button>
                </div>
                @if ($orderType === 'dine_in')
                    <select wire:model="tableId" aria-label="Dining table" class="workspace-field mt-2 w-full"><option value="">Select table…</option>@foreach ($tables as $table)<option value="{{ $table->id }}">{{ $table->table_number }} — {{ $table->zone }}</option>@endforeach</select>
                @else
                    <div class="mt-2 grid gap-2 min-[400px]:grid-cols-2"><input wire:model="customerName" aria-label="Customer name (optional)" placeholder="Customer name (optional)" class="workspace-field w-full"><input wire:model="customerPhone" type="tel" aria-label="Phone (optional)" placeholder="Phone (optional)" class="workspace-field w-full"></div>
                @endif
                <div class="scrollbar-thin mt-4 min-h-0 flex-1 space-y-2 overflow-y-auto">
                    @forelse ($cart as $key => $line)
                        <div wire:key="ticket-line-{{ $key }}" class="rounded-xl border border-workspace-line bg-workspace p-3">
                            <div class="flex items-start justify-between gap-2"><div class="min-w-0"><p class="text-sm font-semibold wrap-anywhere">{{ $line['name'] }}</p>@foreach ($line['modifiers'] as $modifier)<p class="mt-1 text-xs text-workspace-muted">+ {{ $modifier['name'] }} · RM {{ number_format($modifier['price'], 2) }}</p>@endforeach @if ($line['notes'])<p class="mt-1 text-xs text-workspace-muted">{{ $line['notes'] }}</p>@endif</div><button type="button" wire:click="removeCartLine('{{ $key }}')" class="grid size-8 shrink-0 place-items-center rounded-lg text-rose-700 hover:bg-rose-50" aria-label="Remove {{ $line['name'] }}"><x-workspace.control-icon name="close" /></button></div>
                            <div class="mt-2 flex items-center justify-between gap-2"><div class="flex items-center gap-2"><button type="button" wire:click="updateCartQuantity('{{ $key }}', {{ $line['quantity'] - 1 }})" class="pos-qty-btn" aria-label="Decrease quantity for {{ $line['name'] }}"><x-workspace.control-icon name="minus" /></button><span class="w-6 text-center font-bold tabular-nums">{{ $line['quantity'] }}</span><button type="button" wire:click="updateCartQuantity('{{ $key }}', {{ $line['quantity'] + 1 }})" class="pos-qty-btn" aria-label="Increase quantity for {{ $line['name'] }}"><x-workspace.control-icon name="plus" /></button></div><span class="text-right text-sm font-bold tabular-nums">RM {{ number_format(($line['unit_price'] + $line['modifiers_total']) * $line['quantity'], 2) }}</span></div>
                        </div>
                    @empty
                        <div class="grid min-h-28 place-content-center gap-1 rounded-lg border border-dashed border-workspace-line bg-workspace px-3 text-center text-sm text-workspace-muted"><p class="font-semibold text-workspace-ink">Your ticket is empty</p><p>Select a dish from the menu to get started.</p></div>
                    @endforelse
                </div>
                <div class="mt-3 border-t border-workspace-line pt-3">
                    <div class="flex gap-2"><input wire:model="promoCode" aria-label="Promo code" placeholder="Promo code" class="workspace-field flex-1"><button type="button" wire:click="applyPromo" class="workspace-button workspace-button--secondary">Apply</button></div>
                    @error('promoCode')<p class="mt-1 text-xs text-rose-700" role="alert">{{ $message }}</p>@enderror
                    <div class="mt-3 space-y-1 text-xs text-workspace-muted tabular-nums">
                        <div class="flex justify-between gap-2"><span>Subtotal</span><span>RM {{ number_format($pricing['subtotal'], 2) }}</span></div>
                        <div class="flex justify-between gap-2"><span>Promo discount</span><span>− RM {{ number_format($pricing['discount_amount'], 2) }}</span></div>
                        <div class="flex justify-between gap-2"><span>Service charge</span><span>RM {{ number_format($pricing['service_charge_amount'], 2) }}</span></div>
                        <div class="flex justify-between gap-2"><span>SST</span><span>RM {{ number_format($pricing['sst_amount'], 2) }}</span></div>
                        <div class="flex justify-between gap-2"><span>5-sen cash rounding</span><span>{{ $cashPricing['rounding_adjustment'] >= 0 ? '+' : '−' }} RM {{ number_format(abs($cashPricing['rounding_adjustment']), 2) }}</span></div>
                        <div class="flex justify-between gap-2 border-t border-workspace-line pt-2 text-base font-bold text-workspace-ink"><span>Grand total</span><span>RM {{ number_format($pricing['grand_total'], 2) }}</span></div>
                    </div>
                    @error('cart')<p class="mt-2 text-xs text-rose-700" role="alert">{{ $message }}</p>@enderror
                    @if ($cart)
                        <button type="button" wire:click="sendToKitchen" wire:loading.attr="disabled" class="workspace-button workspace-button--secondary mt-3 w-full">Send to kitchen (unpaid)</button>
                        <button type="button" wire:click="beginWalkInPayment" wire:loading.attr="disabled" class="pos-pay-btn mt-2 min-h-12">Charge & pay now</button>
                    @endif
                </div>
            </div>
        @endif
    </aside>

    <div class="sticky bottom-0 z-20 flex items-center justify-between gap-3 border-t border-workspace-line bg-white px-4 pt-3 pb-safe lg:hidden">
        <div class="min-w-0"><p class="text-xs text-workspace-muted">{{ $activeOrder ? 'Balance due' : 'Grand total' }}</p><p class="text-lg font-bold tabular-nums">RM {{ number_format($activeOrder ? $this->balanceDue() : ($settledOrder?->grand_total ?? $pricing['grand_total']), 2) }}</p></div>
        <button type="button" @click="showPane(mobilePane === 'ticket' ? 'catalog' : 'ticket')" :class="mobilePane === 'ticket' ? 'workspace-button--secondary' : 'workspace-button--primary'" class="workspace-button touch-large min-h-12 max-w-[60%]">
            <span x-text="mobilePane === 'ticket' ? 'Back to catalog' : 'View Ticket / Pay'">View Ticket / Pay</span>
        </button>
    </div>

    @if ($customizingItemId)
        @php($customItem = \App\Models\MenuItem::with('modifiers')->find($customizingItemId))
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="customize-title" wire:keydown.escape="$set('customizingItemId', null)">
            <div class="workspace-dialog w-full max-w-xl p-5">
                <div class="flex items-start justify-between gap-3"><div><h2 id="customize-title" class="text-xl font-bold wrap-anywhere">{{ $customItem?->name }}</h2><p class="text-sm text-workspace-muted">RM {{ number_format((float) $customItem?->price, 2) }} base price</p></div><button type="button" wire:click="$set('customizingItemId', null)" class="workspace-button workspace-button--quiet min-w-10 px-2" aria-label="Close customization"><x-workspace.control-icon name="close" /></button></div>
                @foreach ($customItem?->modifiers->groupBy('group_name') ?? [] as $group => $modifiers)
                    <fieldset class="mt-4"><legend class="mb-2 text-sm font-semibold">{{ $group }} @if($modifiers->contains(fn($m)=>(bool)$m->pivot->is_required))<span class="ml-1 text-xs text-rose-700">Required</span>@endif</legend><div class="space-y-2">@foreach ($modifiers as $modifier)<label class="flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border border-workspace-line px-3 has-checked:bg-service-soft"><input type="checkbox" value="{{ $modifier->id }}" wire:click="toggleModifier({{ $modifier->id }})" @checked(in_array($modifier->id, $selectedModifiers)) class="size-5 shrink-0 rounded"><span class="min-w-0 flex-1 text-sm font-semibold wrap-anywhere">{{ $modifier->name }}</span><span class="shrink-0 text-xs text-workspace-muted tabular-nums">+ RM {{ number_format((float) $modifier->price_delta, 2) }}</span></label>@endforeach</div></fieldset>
                @endforeach
                @error('selectedModifiers')<p class="mt-2 text-xs text-rose-700" role="alert">{{ $message }}</p>@enderror
                <div class="mt-4 grid grid-cols-[1fr_2fr] gap-3"><label class="min-w-0 text-sm font-semibold">Quantity<input type="number" min="1" max="99" wire:model="customQuantity" class="workspace-field mt-1 w-full"></label><label class="min-w-0 text-sm font-semibold">Kitchen note<input maxlength="255" wire:model="itemNotes" placeholder="No onions…" class="workspace-field mt-1 w-full"></label></div>
                <button type="button" wire:click="addCustomizedItem" wire:loading.attr="disabled" class="workspace-button workspace-button--primary mt-5 min-h-12 w-full">Add to ticket</button>
            </div>
        </div>
    @endif

    @if ($showPaymentModal)
        <div wire:key="pos-payment-dialog" x-data="{ submittingPayment: false, paymentRequestFailed: false }" x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="payment-title" x-on:keydown.escape="if (! submittingPayment) $wire.cancelPayment()">
            <div class="workspace-dialog w-full max-w-lg p-5">
                <div class="flex items-start justify-between gap-3">
                    <div><h2 id="payment-title" class="text-xl font-bold tracking-tight">Collect payment</h2><p class="mt-1 text-sm font-semibold tabular-nums text-workspace-muted">Balance due · RM {{ number_format($tenderBalance, 2) }}</p></div>
                    <button type="button" wire:click="cancelPayment" x-bind:disabled="submittingPayment" class="workspace-button workspace-button--quiet min-w-10 px-2" aria-label="Close payment"><x-workspace.control-icon name="close" /></button>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-2" role="group" aria-label="Payment method">
                    @foreach ($methods as $method => $label)
                        <button type="button" wire:click="$set('paymentMethod', '{{ $method }}')" aria-pressed="{{ $paymentMethod === $method ? 'true' : 'false' }}" class="workspace-filter min-h-12 text-xs">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <label class="min-w-0 text-sm font-semibold">Applied to bill<input type="number" min="0.01" step="0.01" wire:model.live="paymentAmount" class="workspace-field mt-1 w-full"></label>
                    @if ($paymentMethod === 'cash')
                        <label class="min-w-0 text-sm font-semibold">Cash received<input type="number" min="0" step="0.01" wire:model.live="cashTendered" class="workspace-field mt-1 w-full"></label>
                    @else
                        <label class="min-w-0 text-sm font-semibold">Transaction reference<input wire:model="externalTxnRef" maxlength="100" class="workspace-field mt-1 w-full"></label>
                    @endif
                </div>
                @if ($paymentMethod === 'cash')
                    <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5">
                        @foreach (['Exact' => $tenderBalance, 'RM 10' => 10, 'RM 20' => 20, 'RM 50' => 50, 'RM 100' => 100] as $label => $amount)
                            <button type="button" wire:click="setTenderAmount({{ $amount }})" class="workspace-button workspace-button--secondary touch-large px-2 text-xs">{{ $label }}</button>
                        @endforeach
                    </div>
                @endif
                @if ($errors->any())
                    <ul class="mt-2 text-sm text-rose-700" role="alert">
                        @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
                    </ul>
                @endif
                <p x-cloak x-show="paymentRequestFailed" class="mt-2 text-sm text-rose-700" role="alert">Payment could not be confirmed. Check the order status before retrying.</p>
                @if ($paymentMethod === 'cash')
                    <p class="mt-3 rounded-lg bg-workspace px-3 py-2 text-right text-sm font-bold tabular-nums">Change due · RM {{ number_format($changeDue, 2) }}</p>
                @endif
                @if ($tenders)<div class="mt-3 space-y-1 border-t border-workspace-line pt-3">@foreach ($tenders as $index => $tender)<div class="flex items-center justify-between text-sm"><span>{{ $methods[$tender['method']] }} · RM {{ number_format($tender['amount'], 2) }}</span><button type="button" wire:click="removeTender({{ $index }})" class="workspace-button workspace-button--danger">Remove</button></div>@endforeach</div>@endif
                <div class="mt-4 grid gap-2 sm:grid-cols-[1fr_1.4fr]">
                    <button type="button" wire:click="addTender" wire:loading.attr="disabled" @disabled($tenderBalance <= 0) class="workspace-button workspace-button--secondary min-h-12">Add split tender</button>
                    <button type="button" x-bind:disabled="submittingPayment" wire:loading.attr="disabled" wire:target="completePayment" class="workspace-button workspace-button--primary min-h-12"
                        x-on:click="
                            if (submittingPayment) return;
                            submittingPayment = true;
                            paymentRequestFailed = false;
                            const receiptWindow = window.open('about:blank', '_blank');
                            if (receiptWindow) receiptWindow.opener = null;
                            try {
                                const url = await $wire.completePayment();
                                if (typeof url === 'string' && receiptWindow && !receiptWindow.closed) {
                                    receiptWindow.location.replace(new URL(url, window.location.href).href);
                                } else {
                                    receiptWindow?.close();
                                }
                            } catch {
                                receiptWindow?.close();
                                paymentRequestFailed = true;
                            } finally {
                                submittingPayment = false;
                            }
                        ">
                        <span wire:loading.remove wire:target="completePayment">Complete payment & print receipt</span>
                        <span wire:loading wire:target="completePayment" role="status">Completing payment…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if ($showCloseShiftModal)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="close-shift-title" wire:keydown.escape="$set('showCloseShiftModal', false)">
            <div class="workspace-dialog w-full max-w-lg p-5">
                <h2 id="close-shift-title" class="text-xl font-bold">Close shift</h2>
                @if($shiftSummary)
                    <dl class="mt-4 divide-y divide-workspace-line rounded-lg border border-workspace-line px-3 text-sm tabular-nums">
                        @foreach(['opening_cash'=>'Opening cash','cash_net'=>'Cash sales','qr_duitnow_total'=>'DuitNow QR','card_total'=>'Card','e_wallet_total'=>'E-Wallet','expected_cash'=>'Expected drawer cash','gross_sales'=>'Gross sales'] as $key=>$label)
                            <div class="flex justify-between gap-2 py-2"><dt class="text-workspace-muted">{{ $label }}</dt><dd class="font-semibold">RM {{ number_format($shiftSummary[$key], 2) }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                <label class="mt-4 block text-sm font-semibold">Actual cash counted<input type="number" min="0" step="0.01" wire:model="actualCash" class="workspace-field mt-1 w-full"></label>
                @error('actualCash')<p class="mt-1 text-xs text-rose-700" role="alert">{{ $message }}</p>@enderror
                <label class="mt-3 block text-sm font-semibold">Closing notes<textarea wire:model="closingNotes" maxlength="500" rows="2" class="workspace-field mt-1 w-full"></textarea></label>
                <div class="mt-4 flex flex-wrap justify-end gap-2"><button type="button" wire:click="$set('showCloseShiftModal', false)" class="workspace-button workspace-button--quiet">Cancel</button><button type="button" wire:click="closeShift" wire:loading.attr="disabled" class="workspace-button workspace-button--primary">Close & print Z-report</button></div>
            </div>
        </div>
    @endif

    @if ($showShiftModal)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="open-shift-title" wire:keydown.escape="$set('showShiftModal', false)">
            <div class="workspace-dialog w-full max-w-md p-6">
                <h2 id="open-shift-title" class="text-xl font-bold">Open cash drawer shift</h2>
                <p class="mt-2 text-sm text-workspace-muted">Count the opening float before accepting cash payments.</p>
                <label class="mt-5 block text-sm font-semibold">Opening cash float (RM)<input type="number" min="0" step="0.01" wire:model="openingCash" class="workspace-field mt-1 w-full"></label>
                @error('openingCash')<p class="mt-1 text-xs text-rose-700" role="alert">{{ $message }}</p>@enderror
                <div class="mt-5 flex flex-wrap justify-end gap-2">
                    <button type="button" wire:click="$set('showShiftModal', false)" class="workspace-button workspace-button--quiet">Cancel</button>
                    <button type="button" wire:click="openShift" wire:loading.attr="disabled" class="workspace-button workspace-button--primary">Open shift</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showVoidModal)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="void-title" wire:keydown.escape="$set('showVoidModal', false)">
            <div class="workspace-dialog w-full max-w-md p-5">
                <h2 id="void-title" class="text-xl font-bold">Void or refund order</h2>
                <p class="mt-2 text-sm text-workspace-muted">The audit log records your reason. Cashiers also need a manager PIN.</p>
                <label class="mt-4 block text-sm font-semibold">Reason<textarea wire:model="voidReason" rows="3" maxlength="255" class="workspace-field mt-1 w-full"></textarea></label>
                @error('voidReason')<p class="mt-1 text-xs text-rose-700" role="alert">{{ $message }}</p>@enderror
                @if(!auth()->user()->isManagement())
                    <label class="mt-3 block text-sm font-semibold">Manager’s 6-digit PIN<input type="password" inputmode="numeric" maxlength="6" wire:model="managerPin" class="workspace-field mt-1 w-full"></label>
                    @error('managerPin')<p class="mt-1 text-xs text-rose-700" role="alert">{{ $message }}</p>@enderror
                @endif
                <div class="mt-4 flex flex-wrap justify-end gap-2"><button type="button" wire:click="$set('showVoidModal', false)" class="workspace-button workspace-button--quiet">Cancel</button><button type="button" wire:click="voidOrder" wire:loading.attr="disabled" class="workspace-button workspace-button--destructive">Confirm void or refund</button></div>
            </div>
        </div>
    @endif
</div>
