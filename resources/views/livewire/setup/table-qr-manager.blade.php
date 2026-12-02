<div class="mx-auto max-w-7xl space-y-6">
    <header class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
        <div>
            <h1 class="workspace-title">Dining tables & QR codes</h1>
            <p class="workspace-description">
                Each table gets a secure ordering token. Regenerate a token to invalidate old printed QR cards.
            </p>
        </div>
        <div class="flex flex-wrap gap-2 md:shrink-0">
            <a href="{{ route('setup.tables.print-sheet') }}" target="_blank" rel="noopener" class="workspace-button workspace-button--secondary">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2M7 14h10v7H7z" /></svg>
                Print QR sheet
            </a>
            <button type="button" wire:click="openCreate" class="workspace-button workspace-button--primary">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                Add table
            </button>
        </div>
    </header>

    <x-setup.nav-tabs current="setup.tables" />

    @if (session('status'))
        <div role="status" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
            {{ session('status') }}
        </div>
    @endif

    <section class="workspace-surface">
        <div class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 sm:grid-cols-[1fr_auto] sm:items-center">
            <label class="relative block">
                <span class="sr-only">Search tables</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m16 16 4 4" /></svg>
                <input type="search" wire:model.live.debounce.250ms="search" placeholder="Search table number or zone" class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
            </label>
            <label>
                <span class="sr-only">Filter by zone</span>
                <select wire:model.live="zoneFilter" class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100 sm:w-56">
                    <option value="">All zones</option>
                    @foreach ($zones as $zone)
                        <option value="{{ $zone }}">{{ $zone }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="grid gap-4 p-4 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($tables as $table)
                <article wire:key="table-{{ $table->id }}" class="flex flex-col rounded-xl border border-slate-200 bg-white p-4 transition hover:border-slate-300 hover:shadow-md">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-lg font-black tracking-tight text-slate-950">{{ $table->table_number }}</p>
                            <p class="text-xs font-semibold text-slate-500">{{ $table->zone }}</p>
                        </div>
                        <span @class([
                            'rounded-full px-2.5 py-1 text-[10px] font-bold',
                            'bg-emerald-100 text-emerald-800' => $table->status === 'available',
                            'bg-sky-100 text-sky-800' => $table->status === 'occupied',
                            'bg-amber-100 text-amber-800' => $table->status === 'reserved',
                            'bg-slate-200 text-slate-600' => $table->status === 'maintenance',
                        ])>{{ ucfirst($table->status) }}</span>
                    </div>

                    <dl class="mt-3 grid grid-cols-2 gap-2 text-xs">
                        <div class="rounded-lg bg-slate-50 p-2">
                            <dt class="font-semibold text-slate-500">Seats</dt>
                            <dd class="mt-0.5 font-bold text-slate-900">{{ $table->capacity }}</dd>
                        </div>
                        <div class="rounded-lg bg-slate-50 p-2">
                            <dt class="font-semibold text-slate-500">Access</dt>
                            <dd class="mt-0.5 font-bold {{ $table->is_active ? 'text-emerald-700' : 'text-slate-500' }}">{{ $table->is_active ? 'Active' : 'Inactive' }}</dd>
                        </div>
                    </dl>

                    <div class="mt-4 flex flex-wrap items-center gap-1 border-t border-slate-100 pt-3">
                        <button type="button" wire:click="previewQr({{ $table->id }})" class="min-h-8 rounded-lg bg-workspace-inverse px-3 text-xs font-bold text-white hover:bg-workspace-inverse-hover">View QR</button>
                        <a href="{{ route('setup.tables.qr-download', $table) }}" class="min-h-8 rounded-lg px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100 max-lg:inline-flex max-lg:items-center">Download SVG</a>
                        <button type="button" wire:click="editTable({{ $table->id }})" class="min-h-8 rounded-lg px-2.5 text-xs font-bold text-slate-700 hover:bg-slate-100">Edit</button>
                        <button type="button" wire:click="toggleActive({{ $table->id }})" class="min-h-8 rounded-lg px-2.5 text-xs font-bold text-amber-700 hover:bg-amber-50">{{ $table->is_active ? 'Disable' : 'Enable' }}</button>
                        <button type="button" wire:click="deleteTable({{ $table->id }})" wire:confirm="Delete table {{ $table->table_number }}?" class="ml-auto min-h-8 rounded-lg px-2.5 text-xs font-bold text-slate-500 hover:bg-rose-50 hover:text-rose-700">Delete</button>
                    </div>
                </article>
            @empty
                <div class="col-span-full rounded-xl border border-dashed border-slate-300 bg-slate-50 px-6 py-14 text-center">
                    <p class="text-sm font-bold text-slate-800">No dining tables match that filter.</p>
                    <p class="mt-1 text-xs text-slate-500">Add a table to generate its QR code.</p>
                </div>
            @endforelse
        </div>
    </section>

    @if ($showModal)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="table-form-title" wire:keydown.escape="closeModal">
            <div class="workspace-dialog w-full max-w-lg">
                <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-5">
                    <div>
                        <h2 id="table-form-title" class="text-lg font-black tracking-tight text-slate-950">{{ $editingId ? 'Edit dining table' : 'Create dining table' }}</h2>
                        <p class="mt-1 text-xs text-slate-500">New tables receive a unique 32-character QR token automatically.</p>
                    </div>
                    <button type="button" wire:click="closeModal" class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100" aria-label="Close form">✕</button>
                </header>

                <form wire:submit="saveTable" class="touch-sheet-body space-y-4 px-6 py-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="table-number" class="mb-1.5 block text-xs font-bold text-slate-700">Table number</label>
                            <input id="table-number" wire:model="table_number" type="text" maxlength="30" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('table_number') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="table-zone" class="mb-1.5 block text-xs font-bold text-slate-700">Zone</label>
                            <input id="table-zone" wire:model="zone" type="text" maxlength="50" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('zone') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="table-capacity" class="mb-1.5 block text-xs font-bold text-slate-700">Seats</label>
                            <input id="table-capacity" wire:model="capacity" type="number" min="1" max="50" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('capacity') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="table-status" class="mb-1.5 block text-xs font-bold text-slate-700">Floor status</label>
                            <select id="table-status" wire:model="status" required class="min-h-11 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                @foreach ($statusOptions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('status') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <label class="flex min-h-11 items-center gap-2 text-sm font-semibold text-slate-700">
                        <input type="checkbox" wire:model="is_active" class="size-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                        Accept QR orders at this table
                    </label>

                    <footer class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                        <button type="button" wire:click="closeModal" class="min-h-10 rounded-lg px-4 text-sm font-bold text-slate-600 hover:bg-slate-100">Cancel</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="saveTable" class="workspace-button workspace-button--primary">
                            <span wire:loading.remove wire:target="saveTable">{{ $editingId ? 'Save changes' : 'Create table' }}</span>
                            <span wire:loading wire:target="saveTable">Saving…</span>
                        </button>
                    </footer>
                </form>
            </div>
        </div>
    @endif

    @if ($previewTable)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="qr-preview-title" wire:keydown.escape="closePreview">
            <div class="workspace-dialog w-full max-w-md">
                <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-5">
                    <div>
                        <h2 id="qr-preview-title" class="text-lg font-black tracking-tight text-slate-950">QR code · {{ $previewTable->table_number }}</h2>
                        <p class="mt-1 text-xs text-slate-500">Customers scan this to open the table ordering page.</p>
                    </div>
                    <button type="button" wire:click="closePreview" class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100" aria-label="Close QR preview">✕</button>
                </header>

                <div class="space-y-4 px-6 py-5">
                    <div class="mx-auto w-full max-w-xs rounded-2xl border border-slate-200 bg-[#fff] p-4 shadow-sm">
                        <div class="qr-preview [&>svg]:h-auto [&>svg]:w-full" role="img" aria-label="QR code for table {{ $previewTable->table_number }}">
                            {!! $previewSvg !!}
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">Ordering URL</p>
                        <p class="mt-1 break-all font-mono text-[11px] text-slate-700">{{ $previewUrl }}</p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('setup.tables.qr-download', $previewTableId) }}" class="inline-flex min-h-10 flex-1 items-center justify-center rounded-lg bg-workspace-inverse px-4 text-sm font-bold text-white hover:bg-workspace-inverse-hover">Download SVG</a>
                        <button type="button" wire:click="regenerateQr({{ $previewTableId }})" wire:confirm="Regenerate the QR token? Printed QR codes for this table will stop working." class="inline-flex min-h-10 items-center justify-center rounded-lg border border-amber-300 bg-amber-50 px-4 text-sm font-bold text-amber-900 hover:bg-amber-100">Regenerate token</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
