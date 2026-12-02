<div class="mx-auto max-w-7xl space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="workspace-title">Menu items</h1>
            <p class="workspace-description">
                Control pricing, availability, modifiers and the ingredient recipe behind every dish.
            </p>
        </div>
        <button type="button" wire:click="openCreate" class="workspace-button workspace-button--primary shrink-0">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
            Add menu item
        </button>
    </header>

    <x-setup.nav-tabs current="setup.menu-items" />

    @if (session('status'))
        <div role="status" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
            {{ session('status') }}
        </div>
    @endif

    <section class="workspace-surface">
        <div class="grid gap-3 border-b border-workspace-line p-4 min-[390px]:grid-cols-2 md:grid-cols-[minmax(0,1fr)_auto_auto] md:items-center">
            <label class="relative block min-w-0 min-[390px]:col-span-2 md:col-span-1">
                <span class="sr-only">Search menu items</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m16 16 4 4" /></svg>
                <input
                    type="search"
                    wire:model.live.debounce.250ms="search"
                    placeholder="Search dish name, SKU or slug"
                    class="workspace-field w-full pl-9"
                >
            </label>

            <label>
                <span class="sr-only">Filter by category</span>
                <select wire:model.live="categoryFilter" class="workspace-field w-full md:w-40 xl:w-52">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
            </label>

            <label>
                <span class="sr-only">Filter by availability</span>
                <select wire:model.live="availabilityFilter" class="workspace-field w-full md:w-40">
                    <option value="all">All availability</option>
                    <option value="available">Available</option>
                    <option value="unavailable">Unavailable</option>
                </select>
            </label>
        </div>

        <div class="grid gap-4 p-4 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($menuItems as $menuItem)
                <article wire:key="menu-item-{{ $menuItem->id }}" class="workspace-surface flex min-w-0 flex-col">
                    @if ($menuItem->image_path)
                        <img src="{{ asset('storage/'.$menuItem->image_path) }}" alt="{{ $menuItem->name }}" loading="lazy" class="aspect-video w-full rounded-t-xl border-b border-workspace-line object-cover">
                    @endif
                    <div class="flex flex-1 flex-col p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h2 class="text-sm font-bold wrap-anywhere">{{ $menuItem->name }}</h2>
                                <p class="mt-1 text-xs wrap-anywhere text-workspace-muted">{{ $menuItem->category?->name ?? 'Uncategorised' }} · {{ $menuItem->sku }}</p>
                            </div>
                            <p class="shrink-0 text-sm font-bold tabular-nums">{{ config('restaurant.currency.symbol') }} {{ number_format((float) $menuItem->price, 2) }}</p>
                        </div>

                        <p class="mt-2 text-xs text-workspace-muted">{{ str_replace('_', ' ', ucfirst($menuItem->prep_station)) }} · {{ $menuItem->prep_time_minutes }} min · {{ $menuItem->modifiers->count() }} modifiers</p>
                        <div class="mt-auto flex flex-wrap gap-1.5 pt-3 text-xs font-semibold">
                            <span @class(['rounded-md px-2 py-1', 'bg-emerald-50 text-emerald-800' => $menuItem->is_available, 'bg-workspace text-workspace-muted' => ! $menuItem->is_available])>{{ $menuItem->is_available ? 'Available' : 'Unavailable' }}</span>
                            @if ($menuItem->is_featured)
                                <span class="rounded-md bg-workspace px-2 py-1 text-workspace-muted">Featured</span>
                            @endif
                        </div>

                        <div class="mt-3 flex flex-wrap items-start gap-1.5 border-t border-workspace-line pt-3">
                            <button type="button" wire:click="editItem({{ $menuItem->id }})" class="workspace-button workspace-button--secondary px-3 text-xs">Edit</button>
                            <button type="button" wire:click="toggleAvailability({{ $menuItem->id }})" wire:loading.attr="disabled" class="workspace-button workspace-button--quiet px-3 text-xs">{{ $menuItem->is_available ? 'Mark unavailable' : 'Mark available' }}</button>
                            <details class="w-full">
                                <summary class="min-h-10 cursor-pointer rounded-lg px-3 py-2 text-xs font-semibold leading-6 text-workspace-muted hover:bg-workspace">More options</summary>
                                <div class="flex flex-wrap gap-1.5 p-1">
                                    <button type="button" wire:click="toggleFeatured({{ $menuItem->id }})" wire:loading.attr="disabled" class="workspace-button workspace-button--quiet px-3 text-xs">{{ $menuItem->is_featured ? 'Unfeature' : 'Feature' }}</button>
                                    <button type="button" wire:click="deleteItem({{ $menuItem->id }})" wire:confirm="Delete {{ $menuItem->name }}?" class="workspace-button workspace-button--danger px-3 text-xs">Delete</button>
                                </div>
                            </details>
                        </div>
                    </div>
                </article>
            @empty
                <div class="workspace-empty col-span-full">
                    <p class="text-sm font-bold text-slate-800">No menu items match those filters.</p>
                    <p class="mt-1 text-xs text-slate-500">Clear the search or add a new dish.</p>
                </div>
            @endforelse
        </div>

        <footer class="flex flex-col gap-3 border-t border-slate-100 px-5 py-3 text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between">
            <span>{{ $menuItems->total() }} menu {{ $menuItems->total() === 1 ? 'item' : 'items' }}</span>
            {{ $menuItems->links() }}
        </footer>
    </section>

    @if ($showModal)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="menu-item-form-title" wire:keydown.escape="closeModal">
            <div class="workspace-dialog w-full max-w-4xl">
                <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-5">
                    <div>
                        <h2 id="menu-item-form-title" class="text-lg font-black tracking-tight text-slate-950">{{ $editingId ? 'Edit menu item' : 'Create menu item' }}</h2>
                        <p class="mt-1 text-xs text-slate-500">Prices are stored in MYR. Photos are served from the public disk.</p>
                    </div>
                    <button type="button" wire:click="closeModal" class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100" aria-label="Close form">✕</button>
                </header>

                <form wire:submit="saveItem" class="touch-sheet-body space-y-6 px-6 py-5">
                    <section class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="item-category" class="mb-1.5 block text-xs font-bold text-slate-700">Category</label>
                            <select id="item-category" wire:model="category_id" required class="min-h-11 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                <option value="">Choose a category</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                            @error('category_id') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="item-name" class="mb-1.5 block text-xs font-bold text-slate-700">Item name</label>
                            <input id="item-name" wire:model.live.debounce.300ms="name" type="text" maxlength="150" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('name') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="item-sku" class="mb-1.5 block text-xs font-bold text-slate-700">SKU</label>
                            <input id="item-sku" wire:model="sku" type="text" maxlength="50" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 font-mono text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('sku') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="item-slug" class="mb-1.5 block text-xs font-bold text-slate-700">Slug</label>
                            <input id="item-slug" wire:model="slug" type="text" maxlength="170" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 font-mono text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('slug') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="item-price" class="mb-1.5 block text-xs font-bold text-slate-700">Selling price</label>
                                <input id="item-price" wire:model="price" type="number" step="0.01" min="0" max="99999.99" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                @error('price') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="item-cost" class="mb-1.5 block text-xs font-bold text-slate-700">Cost price</label>
                                <input id="item-cost" wire:model="cost_price" type="number" step="0.01" min="0" max="99999.99" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                @error('cost_price') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="item-description" class="mb-1.5 block text-xs font-bold text-slate-700">Description <span class="font-normal text-slate-400">optional</span></label>
                            <textarea id="item-description" wire:model="description" rows="2" maxlength="1000" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100"></textarea>
                            @error('description') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="item-station" class="mb-1.5 block text-xs font-bold text-slate-700">Prep station</label>
                                <select id="item-station" wire:model="prep_station" required class="min-h-11 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                    @foreach ($prepStations as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('prep_station') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="item-prep" class="mb-1.5 block text-xs font-bold text-slate-700">Prep minutes</label>
                                <input id="item-prep" wire:model="prep_time_minutes" type="number" min="1" max="180" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                @error('prep_time_minutes') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="item-sort" class="mb-1.5 block text-xs font-bold text-slate-700">Sort order</label>
                                <input id="item-sort" wire:model="sort_order" type="number" min="0" max="9999" class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                @error('sort_order') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                            </div>
                            <div class="flex flex-col justify-end gap-1 pb-1 text-sm font-semibold text-slate-700">
                                <label class="flex items-center gap-2"><input type="checkbox" wire:model="is_available" class="size-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"> Available</label>
                                <label class="flex items-center gap-2"><input type="checkbox" wire:model="is_featured" class="size-4 rounded border-slate-300 text-amber-500 focus:ring-amber-500"> Featured</label>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <label for="menu-item-photo" class="text-sm font-semibold">Photo</label>
                        <div class="mt-3 flex flex-wrap items-center gap-4">
                            <div class="size-24 overflow-hidden rounded-xl border border-slate-200 bg-white">
                                @if ($photo)
                                    <img src="{{ $photo->temporaryUrl() }}" alt="New photo preview" class="size-full object-cover">
                                @elseif ($existingImagePath)
                                    <img src="{{ asset('storage/'.$existingImagePath) }}" alt="Current photo" class="size-full object-cover">
                                @else
                                    <div class="grid size-full place-items-center text-xs text-workspace-muted">No image</div>
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                <input id="menu-item-photo" type="file" wire:model="photo" aria-describedby="menu-item-photo-hint" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="block w-full text-sm text-workspace-muted file:mr-3 file:min-h-10 file:rounded-lg file:border file:border-workspace-line file:bg-white file:px-3 file:text-xs file:font-semibold file:text-workspace-ink hover:file:bg-workspace">
                                <p id="menu-item-photo-hint" class="mt-1 text-xs text-workspace-muted">JPG, PNG or WebP · maximum 2 MB.</p>
                                @error('photo') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                                <div wire:loading wire:target="photo" class="mt-1 text-xs font-semibold text-emerald-700">Uploading…</div>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-xl border border-slate-200 p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-bold text-slate-800">Modifiers</p>
                                <p class="mt-0.5 text-[11px] text-slate-500">Attach reusable add-ons and preferences to this dish.</p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-2 py-1 text-[10px] font-bold text-slate-600">{{ collect($selectedModifiers)->where('attached', true)->count() }} attached</span>
                        </div>

                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            @foreach ($modifierGroups as $groupName => $modifiers)
                                <div class="rounded-lg border border-slate-200 bg-slate-50/60 p-3">
                                    <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ $groupName }}</p>
                                    <div class="mt-2 space-y-2">
                                        @foreach ($modifiers as $modifier)
                                            @php($state = $selectedModifiers[$modifier->id] ?? ['attached' => false, 'is_required' => false, 'max_selections' => 1])
                                            <div wire:key="modifier-{{ $modifier->id }}" class="rounded-lg bg-white p-2 ring-1 ring-inset ring-slate-200">
                                                <label class="flex items-center justify-between gap-2 text-xs font-semibold text-slate-700">
                                                    <span class="flex items-center gap-2">
                                                        <input type="checkbox" wire:model.live="selectedModifiers.{{ $modifier->id }}.attached" class="size-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                                        {{ $modifier->name }}
                                                    </span>
                                                    <span class="text-[10px] font-bold text-slate-500">+{{ config('restaurant.currency.symbol') }}{{ number_format((float) $modifier->price_delta, 2) }}</span>
                                                </label>
                                                @if ($state['attached'])
                                                    <div class="mt-2 grid grid-cols-2 gap-2">
                                                        <label class="flex items-center gap-1.5 text-[10px] font-semibold text-slate-600">
                                                            <input type="checkbox" wire:model="selectedModifiers.{{ $modifier->id }}.is_required" class="size-3.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                                            Required
                                                        </label>
                                                        <label class="flex items-center justify-end gap-1 text-[10px] font-semibold text-slate-600">
                                                            Max
                                                            <input type="number" wire:model="selectedModifiers.{{ $modifier->id }}.max_selections" min="1" max="50" class="w-14 rounded border border-slate-200 px-1.5 py-0.5 text-[10px]">
                                                        </label>
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @error('selectedModifiers.*.max_selections') <p class="mt-2 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </section>

                    <section class="rounded-xl border border-slate-200 p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-bold text-slate-800">Recipe ingredients</p>
                                <p class="mt-0.5 text-[11px] text-slate-500">Quantities are consumed when this item is sold.</p>
                            </div>
                            <button type="button" wire:click="addRecipeRow" class="min-h-8 rounded-lg border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 hover:bg-slate-50">Add ingredient</button>
                        </div>

                        <div class="mt-3 space-y-2">
                            @forelse ($recipeRows as $index => $row)
                                <div wire:key="recipe-{{ $index }}" class="grid gap-2 sm:grid-cols-[1fr_140px_auto] sm:items-center">
                                    <select wire:model="recipeRows.{{ $index }}.ingredient_id" class="min-h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                        <option value="">Choose ingredient</option>
                                        @foreach ($ingredients as $ingredient)
                                            <option value="{{ $ingredient->id }}">{{ $ingredient->name }} ({{ $ingredient->unit }})</option>
                                        @endforeach
                                    </select>
                                    <input type="number" wire:model="recipeRows.{{ $index }}.quantity_required" step="0.0001" min="0" placeholder="Quantity" class="min-h-10 w-full rounded-lg border border-slate-200 px-3 text-xs outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                    <button type="button" wire:click="removeRecipeRow({{ $index }})" class="min-h-10 rounded-lg px-3 text-xs font-bold text-slate-500 hover:bg-rose-50 hover:text-rose-700">Remove</button>
                                </div>
                            @empty
                                <p class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-4 text-center text-xs text-slate-500">No recipe ingredients yet.</p>
                            @endforelse
                        </div>
                        @error('recipeRows.*.quantity_required') <p class="mt-2 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </section>

                    <footer class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                        <button type="button" wire:click="closeModal" class="min-h-10 rounded-lg px-4 text-sm font-bold text-slate-600 hover:bg-slate-100">Cancel</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="saveItem,photo" class="workspace-button workspace-button--primary">
                            <span wire:loading.remove wire:target="saveItem">{{ $editingId ? 'Save changes' : 'Create item' }}</span>
                            <span wire:loading wire:target="saveItem">Saving…</span>
                        </button>
                    </footer>
                </form>
            </div>
        </div>
    @endif
</div>
