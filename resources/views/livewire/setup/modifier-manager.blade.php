<div class="mx-auto max-w-7xl space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="workspace-title">Modifiers</h1>
            <p class="workspace-description">
                Build option groups such as add-ons, ice level and spice level, then attach them to dishes.
            </p>
        </div>
        <button type="button" wire:click="openCreate" class="workspace-button workspace-button--primary shrink-0">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
            Add modifier
        </button>
    </header>

    <x-setup.nav-tabs current="setup.modifiers" />

    @if (session('status'))
        <div role="status" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
            {{ session('status') }}
        </div>
    @endif

    <section class="workspace-surface">
        <div class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 sm:grid-cols-[1fr_auto] sm:items-center">
            <label class="relative block">
                <span class="sr-only">Search modifiers</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m16 16 4 4" /></svg>
                <input type="search" wire:model.live.debounce.250ms="search" placeholder="Search modifier or group" class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
            </label>
            <label>
                <span class="sr-only">Filter by group</span>
                <select wire:model.live="groupFilter" class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100 sm:w-56">
                    <option value="">All groups</option>
                    @foreach ($groups as $group)
                        <option value="{{ $group }}">{{ $group }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="space-y-6 p-4">
            @forelse ($modifiers->groupBy('group_name') as $groupName => $groupModifiers)
                <div wire:key="group-{{ md5($groupName) }}" class="overflow-hidden rounded-xl border border-slate-200">
                    <header class="flex items-center justify-between gap-3 bg-slate-50 px-4 py-3">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-500">Group</p>
                            <h2 class="text-sm font-black text-slate-900">{{ $groupName }}</h2>
                        </div>
                        <span class="rounded-full bg-white px-2.5 py-1 text-[10px] font-bold text-slate-600 ring-1 ring-inset ring-slate-200">{{ $groupModifiers->count() }} {{ $groupModifiers->count() === 1 ? 'modifier' : 'modifiers' }}</span>
                    </header>
                    <div class="divide-y divide-slate-100">
                        @foreach ($groupModifiers as $modifier)
                            <div wire:key="modifier-{{ $modifier->id }}" class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-slate-900">
                                        {{ $modifier->name }}
                                        @unless ($modifier->is_active)
                                            <span class="ml-1 rounded-full bg-slate-200 px-2 py-0.5 text-[10px] font-bold text-slate-600">Inactive</span>
                                        @endunless
                                    </p>
                                    <p class="text-xs text-slate-500">{{ $modifier->menu_items_count }} linked {{ $modifier->menu_items_count === 1 ? 'item' : 'items' }}</p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="text-sm font-black text-slate-950">+{{ config('restaurant.currency.symbol') }}{{ number_format((float) $modifier->price_delta, 2) }}</span>
                                    <button type="button" wire:click="editModifier({{ $modifier->id }})" class="min-h-8 rounded-lg px-2.5 text-xs font-bold text-slate-700 hover:bg-slate-100">Edit</button>
                                    <button type="button" wire:click="toggleActive({{ $modifier->id }})" class="min-h-8 rounded-lg px-2.5 text-xs font-bold text-emerald-700 hover:bg-emerald-50">{{ $modifier->is_active ? 'Deactivate' : 'Activate' }}</button>
                                    <button type="button" wire:click="deleteModifier({{ $modifier->id }})" wire:confirm="Delete {{ $modifier->name }}? It will be detached from linked dishes." class="min-h-8 rounded-lg px-2.5 text-xs font-bold text-slate-500 hover:bg-rose-50 hover:text-rose-700">Delete</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-6 py-14 text-center">
                    <p class="text-sm font-bold text-slate-800">No modifiers match that search.</p>
                    <p class="mt-1 text-xs text-slate-500">Add an option group to get started.</p>
                </div>
            @endforelse
        </div>
    </section>

    @if ($showModal)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="modifier-form-title" wire:keydown.escape="closeModal">
            <div class="workspace-dialog w-full max-w-lg">
                <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-5">
                    <div>
                        <h2 id="modifier-form-title" class="text-lg font-black tracking-tight text-slate-950">{{ $editingId ? 'Edit modifier' : 'Create modifier' }}</h2>
                        <p class="mt-1 text-xs text-slate-500">Group names keep the option matrix tidy.</p>
                    </div>
                    <button type="button" wire:click="closeModal" class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100" aria-label="Close form">✕</button>
                </header>

                <form wire:submit="saveModifier" class="touch-sheet-body space-y-4 px-6 py-5">
                    <div>
                        <label for="modifier-name" class="mb-1.5 block text-xs font-bold text-slate-700">Modifier name</label>
                        <input id="modifier-name" wire:model="name" type="text" maxlength="100" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                        @error('name') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="modifier-group" class="mb-1.5 block text-xs font-bold text-slate-700">Group name</label>
                        <input id="modifier-group" wire:model="group_name" type="text" maxlength="80" list="modifier-groups" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                        <datalist id="modifier-groups">
                            @foreach ($groups as $group)
                                <option value="{{ $group }}"></option>
                            @endforeach
                        </datalist>
                        @error('group_name') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="modifier-price" class="mb-1.5 block text-xs font-bold text-slate-700">Price change (MYR)</label>
                            <input id="modifier-price" wire:model="price_delta" type="number" step="0.01" min="0" max="9999.99" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('price_delta') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <label class="flex min-h-11 items-end gap-2 pb-2 text-sm font-semibold text-slate-700">
                            <input type="checkbox" wire:model="is_active" class="size-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                            Active
                        </label>
                    </div>

                    <footer class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                        <button type="button" wire:click="closeModal" class="min-h-10 rounded-lg px-4 text-sm font-bold text-slate-600 hover:bg-slate-100">Cancel</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="saveModifier" class="workspace-button workspace-button--primary">
                            <span wire:loading.remove wire:target="saveModifier">{{ $editingId ? 'Save changes' : 'Create modifier' }}</span>
                            <span wire:loading wire:target="saveModifier">Saving…</span>
                        </button>
                    </footer>
                </form>
            </div>
        </div>
    @endif
</div>
