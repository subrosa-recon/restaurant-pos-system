<div class="mx-auto max-w-7xl space-y-6">
    <header>
        <div>
            <h1 class="workspace-title">Restaurant & tax settings</h1>
            <p class="workspace-description">
                These values appear on receipts, kitchen tickets and every order total calculation.
            </p>
        </div>
    </header>

    <x-setup.nav-tabs current="setup.settings" />

    @if (session('status'))
        <div role="status" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
            {{ session('status') }}
        </div>
    @endif

    <form wire:submit="save" class="grid gap-6 lg:grid-cols-[1.25fr_0.75fr]">
        <div class="space-y-6">
            <section class="workspace-surface p-4 sm:p-6">
                <h2 class="text-lg font-black tracking-tight text-slate-950">Restaurant profile</h2>
                <p class="mt-1 text-xs text-slate-500">Printed on customer receipts and staff tickets.</p>

                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="settings-name" class="mb-1.5 block text-xs font-bold text-slate-700">Restaurant name</label>
                        <input id="settings-name" wire:model="restaurant_name" type="text" maxlength="120" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                        @error('restaurant_name') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="settings-address" class="mb-1.5 block text-xs font-bold text-slate-700">Address</label>
                        <textarea id="settings-address" wire:model="restaurant_address" rows="2" maxlength="300" required class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100"></textarea>
                        @error('restaurant_address') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="settings-phone" class="mb-1.5 block text-xs font-bold text-slate-700">Phone</label>
                        <input id="settings-phone" wire:model="restaurant_phone" type="text" maxlength="40" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                        @error('restaurant_phone') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="settings-footer" class="mb-1.5 block text-xs font-bold text-slate-700">Receipt footer</label>
                        <input id="settings-footer" wire:model="receipt_footer" type="text" maxlength="300" class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                        @error('receipt_footer') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            <section class="workspace-surface p-4 sm:p-6">
                <h2 class="text-lg font-black tracking-tight text-slate-950">Tax & service charges</h2>
                <p class="mt-1 text-xs text-slate-500">Rates are entered as percentages and stored as decimal fractions.</p>

                <div class="mt-5 space-y-4">
                    <div class="rounded-xl border border-slate-200 p-4">
                        <label class="flex items-center justify-between gap-3">
                            <span>
                                <span class="block text-sm font-bold text-slate-900">SST</span>
                                <span class="block text-xs text-slate-500">Malaysian Sales & Service Tax applied after service charge.</span>
                            </span>
                            <input type="checkbox" wire:model.live="sst_enabled" class="size-5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                        </label>

                        <div class="mt-3 max-w-xs">
                            <label for="settings-sst-rate" class="mb-1.5 block text-xs font-bold text-slate-700">SST rate (%)</label>
                            <input id="settings-sst-rate" wire:model.live="sst_rate_percent" type="number" step="0.01" min="0" max="50" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('sst_rate_percent') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 p-4">
                        <label class="flex items-center justify-between gap-3">
                            <span>
                                <span class="block text-sm font-bold text-slate-900">Service charge</span>
                                <span class="block text-xs text-slate-500">Added to dine-in orders before SST.</span>
                            </span>
                            <input type="checkbox" wire:model.live="service_charge_enabled" class="size-5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                        </label>

                        <div class="mt-3 max-w-xs">
                            <label for="settings-service-rate" class="mb-1.5 block text-xs font-bold text-slate-700">Service charge rate (%)</label>
                            <input id="settings-service-rate" wire:model.live="service_charge_rate_percent" type="number" step="0.01" min="0" max="50" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('service_charge_rate_percent') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <label class="flex items-start justify-between gap-3 rounded-xl border border-slate-200 p-4">
                        <span>
                            <span class="block text-sm font-bold text-slate-900">5-sen cash rounding</span>
                            <span class="block text-xs text-slate-500">Round cash totals to the nearest 5 sen, the smallest commonly circulated denomination.</span>
                        </span>
                        <input type="checkbox" wire:model.live="cash_rounding_enabled" class="mt-0.5 size-5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                    </label>
                </div>
            </section>

            <div class="flex justify-end">
                <button type="submit" wire:loading.attr="disabled" wire:target="save" class="workspace-button workspace-button--primary w-full sm:w-auto">
                    <span wire:loading.remove wire:target="save">Save settings</span>
                    <span wire:loading wire:target="save">Saving…</span>
                </button>
            </div>
        </div>

        <aside class="space-y-4">
            <section class="workspace-surface p-4 sm:p-6">
                <h2 class="text-lg font-bold">Order calculation</h2>
                <p class="mt-1 text-sm text-workspace-muted">Preview the total without saving your changes.</p>

                <label for="settings-preview-subtotal" class="mt-4 block">
                    <span class="text-sm font-semibold">Sample subtotal (RM)</span>
                    <input id="settings-preview-subtotal" wire:model.live.debounce.250ms="previewSubtotal" type="number" step="0.01" min="0" max="999999.99" class="workspace-field mt-1.5 w-full">
                    @error('previewSubtotal') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                </label>

                <dl class="mt-5 space-y-2 text-sm text-workspace-muted tabular-nums">
                    <div class="flex items-center justify-between gap-3">
                        <dt>Subtotal</dt>
                        <dd>RM {{ number_format($preview['subtotal'], 2) }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt>Service charge ({{ number_format((float) $service_charge_rate_percent, 2) }}%)</dt>
                        <dd>RM {{ number_format($preview['serviceCharge'], 2) }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt>SST ({{ number_format((float) $sst_rate_percent, 2) }}%)</dt>
                        <dd>RM {{ number_format($preview['sst'], 2) }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 border-t border-workspace-line pt-2">
                        <dt>Exact total</dt>
                        <dd>RM {{ number_format($preview['total'], 2) }}</dd>
                    </div>
                    @if ($cash_rounding_enabled)
                        <div class="flex items-center justify-between gap-3 text-xs">
                            <dt>5-sen rounding</dt>
                            <dd>{{ $preview['roundingAdjustment'] >= 0 ? '+' : '' }}RM {{ number_format($preview['roundingAdjustment'], 2) }}</dd>
                        </div>
                    @endif
                </dl>

                <div class="mt-4 flex flex-wrap items-baseline justify-between gap-2 rounded-lg bg-workspace p-3">
                    <p class="text-sm font-semibold text-workspace-muted">Customer pays</p>
                    <p class="text-xl font-bold tabular-nums">RM {{ number_format($preview['roundedTotal'], 2) }}</p>
                </div>
            </section>

            <section class="workspace-surface p-5 text-sm text-workspace-muted">
                <p class="font-bold text-slate-800">Calculation order</p>
                <p class="mt-2 leading-relaxed">Subtotal → service charge → SST → 5-sen cash rounding. Card payments keep the exact total.</p>
            </section>
        </aside>
    </form>
</div>
