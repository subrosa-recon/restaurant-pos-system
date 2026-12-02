<div class="mx-auto max-w-7xl space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="workspace-title">Menu categories</h1>
            <p class="workspace-description">
                Group dishes into the sections customers see. Sort order controls the menu sequence.
            </p>
        </div>
        <button type="button" wire:click="openCreate" class="workspace-button workspace-button--primary shrink-0">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
            Add category
        </button>
    </header>

    <x-setup.nav-tabs current="setup.categories" />

    @if (session('status'))
        <div role="status" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">{{ session('error') }}</div>
    @endif

    @error('category')
        <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">{{ $message }}</div>
    @enderror

    <section class="workspace-table">
        <div class="border-b border-slate-200 bg-slate-50/70 p-4">
            <label class="relative block sm:max-w-md">
                <span class="sr-only">Search categories</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m16 16 4 4" /></svg>
                <input
                    type="search"
                    wire:model.live.debounce.250ms="search"
                    placeholder="Search category name or slug"
                    class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100"
                >
            </label>
        </div>

        <div class="w-full overflow-x-auto" tabindex="0" role="region" aria-label="Category table">
            <table class="w-full min-w-[720px] text-left">
                <thead class="bg-white text-xs font-semibold text-slate-500">
                    <tr class="border-b border-slate-100">
                        <th scope="col" class="px-5 py-3">Sort</th>
                        <th scope="col" class="px-5 py-3">Category</th>
                        <th scope="col" class="px-5 py-3">Menu items</th>
                        <th scope="col" class="px-5 py-3">Status</th>
                        <th scope="col" class="px-5 py-3 text-right">Manage</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($categories as $category)
                        <tr wire:key="category-{{ $category->id }}" class="group hover:bg-slate-50/80">
                            <td class="px-5 py-4">
                                <span class="inline-flex min-w-8 justify-center rounded-lg bg-slate-100 px-2 py-1 text-xs font-bold text-slate-600">{{ $category->sort_order }}</span>
                            </td>
                            <td class="px-5 py-4">
                                <p class="text-sm font-bold text-slate-900">{{ $category->name }}</p>
                                <p class="text-xs text-slate-500">{{ $category->slug }}{{ $category->description ? ' · '.$category->description : '' }}</p>
                            </td>
                            <td class="px-5 py-4 text-sm font-semibold text-slate-700">{{ $category->menu_items_count }}</td>
                            <td class="px-5 py-4">
                                <span @class([
                                    'inline-flex items-center gap-1.5 text-xs font-semibold',
                                    'text-emerald-700' => $category->is_active,
                                    'text-slate-500' => ! $category->is_active,
                                ])>
                                    <span @class(['size-1.5 rounded-full', 'bg-emerald-500' => $category->is_active, 'bg-slate-400' => ! $category->is_active])></span>
                                    {{ $category->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    <button type="button" wire:click="editCategory({{ $category->id }})" class="min-h-9 rounded-lg px-3 text-xs font-bold text-slate-700 hover:bg-slate-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Edit</button>
                                    <button type="button" wire:click="toggleActive({{ $category->id }})" class="min-h-9 rounded-lg px-3 text-xs font-bold text-slate-500 hover:bg-amber-50 hover:text-amber-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500">{{ $category->is_active ? 'Deactivate' : 'Activate' }}</button>
                                    <button type="button" wire:click="deleteCategory({{ $category->id }})" wire:confirm="Delete the {{ $category->name }} category?" class="min-h-9 rounded-lg px-3 text-xs font-bold text-slate-500 hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500">Delete</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-14 text-center">
                                <p class="text-sm font-bold text-slate-800">No categories match that search.</p>
                                <p class="mt-1 text-xs text-slate-500">Add a category to start building the menu.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <footer class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            {{ $categories->count() }} {{ $categories->count() === 1 ? 'category' : 'categories' }}
        </footer>
    </section>

    @if ($showModal)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="category-form-title" wire:keydown.escape="closeModal">
            <div class="workspace-dialog w-full max-w-xl">
                <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-5">
                    <div>
                        <h2 id="category-form-title" class="text-lg font-black tracking-tight text-slate-950">{{ $editingId ? 'Edit category' : 'Create category' }}</h2>
                        <p class="mt-1 text-xs text-slate-500">Slugs are used by the customer menu URLs.</p>
                    </div>
                    <button type="button" wire:click="closeModal" class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100" aria-label="Close form">✕</button>
                </header>

                <form wire:submit="saveCategory" class="touch-sheet-body space-y-4 px-6 py-5">
                    <div>
                        <label for="category-name" class="mb-1.5 block text-xs font-bold text-slate-700">Category name</label>
                        <input id="category-name" wire:model.live.debounce.300ms="name" type="text" maxlength="100" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                        @error('name') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="category-slug" class="mb-1.5 block text-xs font-bold text-slate-700">Slug</label>
                        <input id="category-slug" wire:model="slug" type="text" maxlength="120" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 font-mono text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                        @error('slug') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="category-description" class="mb-1.5 block text-xs font-bold text-slate-700">Description <span class="font-normal text-slate-400">optional</span></label>
                        <textarea id="category-description" wire:model="description" rows="3" maxlength="500" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100"></textarea>
                        @error('description') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="category-sort" class="mb-1.5 block text-xs font-bold text-slate-700">Sort order</label>
                            <input id="category-sort" wire:model="sort_order" type="number" min="0" max="9999" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('sort_order') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <label class="flex min-h-11 items-end gap-2 pb-2 text-sm font-semibold text-slate-700">
                            <input type="checkbox" wire:model="is_active" class="size-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                            Visible on menu
                        </label>
                    </div>

                    <footer class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                        <button type="button" wire:click="closeModal" class="min-h-10 rounded-lg px-4 text-sm font-bold text-slate-600 hover:bg-slate-100">Cancel</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="saveCategory" class="workspace-button workspace-button--primary">
                            <span wire:loading.remove wire:target="saveCategory">{{ $editingId ? 'Save changes' : 'Create category' }}</span>
                            <span wire:loading wire:target="saveCategory">Saving…</span>
                        </button>
                    </footer>
                </form>
            </div>
        </div>
    @endif
</div>
