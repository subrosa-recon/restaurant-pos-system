<div class="mx-auto max-w-7xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between">
        <div><h1 class="workspace-title">Inventory & Stock</h1><p class="workspace-description">Track ingredient levels, recipe deductions and stock movements.</p></div>
        <button type="button" wire:click="createIngredient" class="workspace-button workspace-button--primary">Add ingredient</button>
    </header>
    <x-setup.nav-tabs current="setup.inventory" />
    @if (session('status'))<div role="status" class="rounded-xl bg-emerald-50 p-3 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
    <div role="status" @class(['rounded-lg border p-4 text-sm font-semibold', 'border-amber-200 bg-amber-50 text-amber-900' => $lowStockCount > 0, 'border-workspace-line bg-white text-workspace-muted' => $lowStockCount === 0])>
        {{ $lowStockCount > 0 ? $lowStockCount.' '.\Illuminate\Support\Str::plural('ingredient', $lowStockCount).' at or below reorder level.' : 'All active ingredients are above their reorder levels.' }}
    </div>
    <section class="workspace-table">
        <div class="w-full overflow-x-auto" tabindex="0" role="region" aria-label="Ingredient stock table"><table class="w-full min-w-[760px] text-left text-sm">
            <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500"><tr><th class="p-3">Ingredient</th><th class="p-3">Stock</th><th class="p-3">Reorder at</th><th class="p-3">Unit cost</th><th class="p-3">State</th><th class="p-3">Actions</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($ingredients as $ingredient)
                    <tr wire:key="ingredient-{{ $ingredient->id }}">
                        <td class="p-3"><p class="font-bold">{{ $ingredient->name }}</p><p class="text-xs text-slate-500">{{ $ingredient->sku }} · {{ $ingredient->unit }}</p></td>
                        <td class="p-3 font-mono font-bold">{{ number_format((float) $ingredient->current_stock, 4) }} {{ $ingredient->unit }} @if ($ingredient->isLowStock())<span class="ml-1 rounded bg-rose-100 px-2 py-1 text-[9px] font-black uppercase text-rose-700">Low</span>@endif</td>
                        <td class="p-3 font-mono">{{ number_format((float) $ingredient->reorder_level, 4) }} {{ $ingredient->unit }}</td><td class="p-3">RM {{ number_format((float) $ingredient->unit_cost, 4) }}</td>
                        <td class="p-3">{{ $ingredient->is_active ? 'Active' : 'Inactive' }}</td>
                        <td class="p-3"><div class="flex gap-2"><button wire:click="openMovement({{ $ingredient->id }})" class="rounded-lg bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-800">Stock movement</button><button wire:click="viewLedger({{ $ingredient->id }})" class="rounded-lg border px-3 py-2 text-xs font-bold">Ledger</button><button wire:click="editIngredient({{ $ingredient->id }})" class="rounded-lg border px-3 py-2 text-xs font-bold">Edit</button></div></td>
                    </tr>
                @empty<tr><td colspan="6" class="p-10 text-center text-slate-500">No ingredients found.</td></tr>@endforelse
            </tbody>
        </table></div>
    </section>
    @if ($showIngredientModal)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="ingredient-title" wire:keydown.escape="$set('showIngredientModal', false)"><form wire:submit="saveIngredient" class="workspace-dialog w-full max-w-lg space-y-3 p-6">
            <h2 id="ingredient-title" class="text-xl font-black">{{ $ingredientId ? 'Edit ingredient' : 'New ingredient' }}</h2>
            <div class="grid grid-cols-2 gap-3">
                @foreach (['sku'=>'SKU','name'=>'Name','unit'=>'Unit'] as $field=>$label)<label class="text-xs font-bold">{{ $label }}<input wire:model="{{ $field }}" class="mt-1 min-h-10 w-full rounded-lg border px-3">@error($field)<span class="text-rose-600">{{ $message }}</span>@enderror</label>@endforeach
                @foreach (['current_stock'=>'Current stock','reorder_level'=>'Reorder level','unit_cost'=>'Unit cost (RM)'] as $field=>$label)<label class="text-xs font-bold">{{ $label }}<input type="number" step="0.0001" min="0" wire:model="{{ $field }}" @if ($field === 'current_stock' && $ingredientId) disabled @endif class="mt-1 min-h-10 w-full rounded-lg border px-3 disabled:bg-slate-100">@error($field)<span class="text-rose-600">{{ $message }}</span>@enderror</label>@endforeach
            </div><label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_active"> Active ingredient</label>
            <div class="flex flex-wrap justify-end gap-2"><button type="button" wire:click="$set('showIngredientModal', false)" class="workspace-button workspace-button--quiet">Cancel</button><button type="submit" class="workspace-button workspace-button--primary">Save ingredient</button></div>
        </form></div>
    @endif
    @if ($showMovementModal)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="stock-movement-title" wire:keydown.escape="$set('showMovementModal', false)"><form wire:submit="recordMovement" class="workspace-dialog w-full max-w-md space-y-4 p-6">
            <h2 id="stock-movement-title" class="text-xl font-black">Record stock movement</h2><label class="block text-xs font-bold">Movement<select wire:model="movementType" class="mt-1 min-h-11 w-full rounded-xl border px-3"><option value="purchase_in">Stock-in / purchase</option><option value="wastage">Wastage</option><option value="manual_adjustment">Manual adjustment (signed)</option></select></label>
            <label class="block text-xs font-bold">Quantity<input type="number" step="0.0001" wire:model="movementQuantity" class="mt-1 min-h-11 w-full rounded-xl border px-3">@error('movementQuantity')<span class="text-rose-600">{{ $message }}</span>@enderror</label>
            <label class="block text-xs font-bold">Notes<input wire:model="movementNotes" maxlength="255" class="mt-1 min-h-11 w-full rounded-xl border px-3"></label>
            <div class="flex justify-end gap-2"><button type="button" wire:click="$set('showMovementModal', false)" class="workspace-button workspace-button--quiet">Cancel</button><button type="submit" class="workspace-button workspace-button--primary">Record movement</button></div>
        </form></div>
    @endif
    @if ($showLedger)
        <div x-data x-trap.noscroll="true" role="dialog" aria-modal="true" aria-labelledby="stock-ledger-title" wire:keydown.escape="$set('showLedger', false)" class="fixed inset-0 z-50 flex justify-end bg-slate-950/45"><aside class="h-full w-full max-w-2xl overflow-y-auto bg-white p-5 shadow-xl"><header class="flex justify-between gap-3"><div><h2 id="stock-ledger-title" class="text-xl font-bold wrap-anywhere">{{ $ledgerIngredient?->name }}</h2><p class="mt-1 text-sm text-workspace-muted">Stock movement history</p></div><button type="button" wire:click="$set('showLedger', false)" aria-label="Close ledger" class="workspace-button workspace-button--quiet min-w-10 px-2"><x-workspace.control-icon name="close" /></button></header>
            <div class="mt-4 space-y-2">@forelse ($ledger as $entry)<article class="flex justify-between gap-3 rounded-xl border p-3 text-xs"><div><p class="font-black">{{ str_replace('_',' ', ucfirst($entry->type)) }}</p><p class="mt-1 text-slate-500">{{ $entry->created_at?->format('Y-m-d H:i') }} · {{ $entry->user?->name ?? 'System' }} @if($entry->order)· {{ $entry->order->order_number }}@endif</p>@if($entry->notes)<p class="mt-1 text-slate-600">{{ $entry->notes }}</p>@endif</div><div class="text-right font-mono"><p class="{{ (float)$entry->quantity_change < 0 ? 'text-rose-700' : 'text-emerald-700' }}">{{ (float)$entry->quantity_change > 0 ? '+' : '' }}{{ number_format((float)$entry->quantity_change,4) }}</p><p class="mt-1 text-slate-500">Balance {{ number_format((float)$entry->balance_after,4) }}</p></div></article>@empty<p class="p-8 text-center text-slate-500">No movements yet.</p>@endforelse</div>
        </aside></div>
    @endif
</div>
