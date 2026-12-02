<div class="mx-auto max-w-7xl space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="workspace-title">Promo codes</h1>
            <p class="workspace-description">
                Offer percentage or fixed MYR discounts with minimum spend, caps, usage limits and validity windows.
            </p>
        </div>
        <button type="button" wire:click="openCreate" class="workspace-button workspace-button--primary shrink-0">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
            Add promo code
        </button>
    </header>

    <x-setup.nav-tabs current="setup.promos" />

    @if (session('status'))
        <div role="status" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
            {{ session('status') }}
        </div>
    @endif

    <section class="workspace-table">
        <div class="border-b border-slate-200 bg-slate-50/70 p-4">
            <label class="relative block sm:max-w-md">
                <span class="sr-only">Search promo codes</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m16 16 4 4" /></svg>
                <input type="search" wire:model.live.debounce.250ms="search" placeholder="Search code or campaign name" class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
            </label>
        </div>

        <div class="w-full overflow-x-auto" tabindex="0" role="region" aria-label="Promo codes table">
            <table class="w-full min-w-[960px] text-left">
                <thead class="bg-white text-xs font-semibold text-slate-500">
                    <tr class="border-b border-slate-100">
                        <th scope="col" class="px-5 py-3">Promo</th>
                        <th scope="col" class="px-5 py-3">Discount</th>
                        <th scope="col" class="px-5 py-3">Minimum</th>
                        <th scope="col" class="px-5 py-3">Validity</th>
                        <th scope="col" class="px-5 py-3">Usage</th>
                        <th scope="col" class="px-5 py-3">Status</th>
                        <th scope="col" class="px-5 py-3 text-right">Manage</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($promos as $promo)
                        <tr wire:key="promo-{{ $promo->id }}" class="group hover:bg-slate-50/80">
                            <td class="px-5 py-4">
                                <span class="inline-flex rounded-lg bg-workspace-inverse px-2.5 py-1 font-mono text-xs font-bold tracking-wide text-white">{{ $promo->code }}</span>
                                <p class="mt-1.5 text-sm font-semibold text-slate-800">{{ $promo->name }}</p>
                            </td>
                            <td class="px-5 py-4">
                                <p class="text-sm font-black text-slate-950">
                                    @if ($promo->discount_type === 'percentage')
                                        {{ number_format((float) $promo->discount_value, 2) }}%
                                    @else
                                        {{ config('restaurant.currency.symbol') }}{{ number_format((float) $promo->discount_value, 2) }}
                                    @endif
                                </p>
                                @if ($promo->max_discount_amount !== null)
                                    <p class="text-[11px] text-slate-500">Capped at {{ config('restaurant.currency.symbol') }}{{ number_format((float) $promo->max_discount_amount, 2) }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-sm text-slate-700">
                                {{ config('restaurant.currency.symbol') }}{{ number_format((float) $promo->min_order_amount, 2) }}
                            </td>
                            <td class="px-5 py-4 text-xs text-slate-600">
                                <p>From {{ $promo->starts_at?->format('j M Y, g:ia') ?? 'now' }}</p>
                                <p>Until {{ $promo->expires_at?->format('j M Y, g:ia') ?? 'no expiry' }}</p>
                            </td>
                            <td class="px-5 py-4 text-sm font-semibold text-slate-700">
                                {{ $promo->times_used }}<span class="text-slate-400"> / {{ $promo->usage_limit ?? '∞' }}</span>
                            </td>
                            <td class="px-5 py-4">
                                @php($status = $statuses[$promo->id] ?? 'Inactive')
                                <span @class([
                                    'inline-flex rounded-full px-2.5 py-1 text-[10px] font-bold',
                                    'bg-emerald-100 text-emerald-800' => $status === 'Active',
                                    'bg-slate-200 text-slate-600' => $status === 'Inactive',
                                    'bg-rose-100 text-rose-800' => $status === 'Expired',
                                    'bg-amber-100 text-amber-800' => in_array($status, ['Scheduled', 'Exhausted'], true),
                                ])>{{ $status }}</span>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-1">
                                    <button type="button" wire:click="editPromo({{ $promo->id }})" class="min-h-9 rounded-lg px-3 text-xs font-bold text-slate-700 hover:bg-slate-200">Edit</button>
                                    <button type="button" wire:click="toggleActive({{ $promo->id }})" class="min-h-9 rounded-lg px-3 text-xs font-bold text-emerald-700 hover:bg-emerald-50">{{ $promo->is_active ? 'Deactivate' : 'Activate' }}</button>
                                    <button type="button" wire:click="deletePromo({{ $promo->id }})" wire:confirm="Delete promo code {{ $promo->code }}?" class="min-h-9 rounded-lg px-3 text-xs font-bold text-slate-500 hover:bg-rose-50 hover:text-rose-700">Delete</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-14 text-center">
                                <p class="text-sm font-bold text-slate-800">No promo codes match that search.</p>
                                <p class="mt-1 text-xs text-slate-500">Create a campaign to reward returning guests.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <footer class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            {{ $promos->count() }} {{ $promos->count() === 1 ? 'promo code' : 'promo codes' }}
        </footer>
    </section>

    @if ($showModal)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="promo-form-title" wire:keydown.escape="closeModal">
            <div class="workspace-dialog w-full max-w-2xl">
                <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-5">
                    <div>
                        <h2 id="promo-form-title" class="text-lg font-black tracking-tight text-slate-950">{{ $editingId ? 'Edit promo code' : 'Create promo code' }}</h2>
                        <p class="mt-1 text-xs text-slate-500">Codes are normalised to uppercase. Leave validity blank for always-on.</p>
                    </div>
                    <button type="button" wire:click="closeModal" class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100" aria-label="Close form">✕</button>
                </header>

                <form wire:submit="savePromo" class="touch-sheet-body space-y-4 px-6 py-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="promo-code" class="mb-1.5 block text-xs font-bold text-slate-700">Code</label>
                            <input id="promo-code" wire:model="code" type="text" maxlength="50" required placeholder="WELCOME10" class="min-h-11 w-full rounded-lg border border-slate-200 px-3 font-mono text-sm uppercase outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('code') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="promo-name" class="mb-1.5 block text-xs font-bold text-slate-700">Campaign name</label>
                            <input id="promo-name" wire:model="name" type="text" maxlength="120" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('name') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label for="promo-type" class="mb-1.5 block text-xs font-bold text-slate-700">Discount type</label>
                            <select id="promo-type" wire:model.live="discount_type" required class="min-h-11 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                <option value="percentage">Percentage (%)</option>
                                <option value="fixed">Fixed MYR</option>
                            </select>
                            @error('discount_type') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="promo-value" class="mb-1.5 block text-xs font-bold text-slate-700">Discount value</label>
                            <input id="promo-value" wire:model="discount_value" type="number" step="0.01" min="0.01" max="{{ $discount_type === 'percentage' ? 100 : 99999.99 }}" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('discount_value') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="promo-min" class="mb-1.5 block text-xs font-bold text-slate-700">Minimum spend</label>
                            <input id="promo-min" wire:model="min_order_amount" type="number" step="0.01" min="0" max="99999.99" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('min_order_amount') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="promo-max" class="mb-1.5 block text-xs font-bold text-slate-700">Maximum discount <span class="font-normal text-slate-400">optional</span></label>
                            <input id="promo-max" wire:model="max_discount_amount" type="number" step="0.01" min="0.01" max="99999.99" placeholder="No cap" class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('max_discount_amount') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="promo-usage" class="mb-1.5 block text-xs font-bold text-slate-700">Usage limit <span class="font-normal text-slate-400">optional</span></label>
                            <input id="promo-usage" wire:model="usage_limit" type="number" min="1" placeholder="Unlimited" class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('usage_limit') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="promo-start" class="mb-1.5 block text-xs font-bold text-slate-700">Starts at <span class="font-normal text-slate-400">optional</span></label>
                            <input id="promo-start" wire:model="starts_at" type="datetime-local" class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('starts_at') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="promo-expiry" class="mb-1.5 block text-xs font-bold text-slate-700">Expires at <span class="font-normal text-slate-400">optional</span></label>
                            <input id="promo-expiry" wire:model="expires_at" type="datetime-local" class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('expires_at') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <label class="flex min-h-11 items-center gap-2 text-sm font-semibold text-slate-700">
                        <input type="checkbox" wire:model="is_active" class="size-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                        Promo code is active
                    </label>

                    <footer class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                        <button type="button" wire:click="closeModal" class="min-h-10 rounded-lg px-4 text-sm font-bold text-slate-600 hover:bg-slate-100">Cancel</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="savePromo" class="workspace-button workspace-button--primary">
                            <span wire:loading.remove wire:target="savePromo">{{ $editingId ? 'Save changes' : 'Create promo' }}</span>
                            <span wire:loading wire:target="savePromo">Saving…</span>
                        </button>
                    </footer>
                </form>
            </div>
        </div>
    @endif
</div>
