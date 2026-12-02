<?php

declare(strict_types=1);

namespace App\Livewire\Setup;

use App\Livewire\Setup\Concerns\GuardsSetupAccess;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\InventoryTransaction;
use App\Services\InventoryService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Inventory & Stock')]
class InventoryManager extends Component
{
    use GuardsSetupAccess;

    public bool $showIngredientModal = false;

    public bool $showMovementModal = false;

    public bool $showLedger = false;

    public ?int $ingredientId = null;

    public string $sku = '';

    public string $name = '';

    public string $unit = '';

    public string $current_stock = '0';

    public string $reorder_level = '0';

    public string $unit_cost = '0';

    public bool $is_active = true;

    public string $movementType = 'purchase_in';

    public string $movementQuantity = '';

    public string $movementNotes = '';

    public ?int $ledgerIngredientId = null;

    public function createIngredient(): void
    {
        $this->resetIngredientForm();
        $this->showIngredientModal = true;
    }

    public function editIngredient(int $id): void
    {
        $ingredient = Ingredient::query()->findOrFail($id);
        $this->ingredientId = $id;
        $this->sku = $ingredient->sku;
        $this->name = $ingredient->name;
        $this->unit = $ingredient->unit;
        $this->current_stock = (string) $ingredient->current_stock;
        $this->reorder_level = (string) $ingredient->reorder_level;
        $this->unit_cost = (string) $ingredient->unit_cost;
        $this->is_active = $ingredient->is_active;
        $this->showIngredientModal = true;
        $this->resetValidation();
    }

    public function saveIngredient(): void
    {
        $ingredient = $this->ingredientId ? Ingredient::query()->findOrFail($this->ingredientId) : null;
        $data = $this->validate([
            'sku' => ['required', 'string', 'max:50', Rule::unique('ingredients', 'sku')->ignore($ingredient?->id)],
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:20'],
            'current_stock' => ['required', 'numeric', 'min:0'],
            'reorder_level' => ['required', 'numeric', 'min:0'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
        ]);
        if ($ingredient) {
            $old = $ingredient->only(['sku', 'name', 'unit', 'current_stock', 'reorder_level', 'unit_cost', 'is_active']);
            unset($data['current_stock']);
            $ingredient->update($data);
            AuditLog::record('inventory.ingredient_updated', $ingredient, $old, $ingredient->only(array_keys($old)));
        } else {
            $initialStock = (float) $data['current_stock'];
            $data['current_stock'] = 0;
            $ingredient = Ingredient::query()->create($data);
            AuditLog::record('inventory.ingredient_created', $ingredient, null, $ingredient->only(['sku', 'name', 'unit', 'current_stock', 'reorder_level', 'unit_cost', 'is_active']));
            if ($initialStock > 0) {
                app(InventoryService::class)->recordStockMovement($ingredient, 'purchase_in', $initialStock, auth()->id(), 'Opening stock');
            }
        }
        $this->showIngredientModal = false;
        $this->resetIngredientForm();
        session()->flash('status', 'Ingredient saved.');
    }

    public function openMovement(int $id): void
    {
        $this->ingredientId = $id;
        $this->movementType = 'purchase_in';
        $this->movementQuantity = '';
        $this->movementNotes = '';
        $this->showMovementModal = true;
        $this->resetValidation();
    }

    public function recordMovement(): void
    {
        $data = $this->validate([
            'ingredientId' => ['required', 'integer', 'exists:ingredients,id'],
            'movementType' => ['required', Rule::in(['purchase_in', 'wastage', 'manual_adjustment'])],
            'movementQuantity' => ['required', 'numeric', 'not_in:0'],
            'movementNotes' => ['nullable', 'string', 'max:255'],
        ]);
        app(InventoryService::class)->recordStockMovement(
            Ingredient::query()->findOrFail($data['ingredientId']),
            $data['movementType'],
            (float) $data['movementQuantity'],
            auth()->id(),
            $data['movementNotes'] ?: null,
        );
        $this->showMovementModal = false;
        session()->flash('status', 'Stock movement recorded in the immutable ledger.');
    }

    public function viewLedger(int $id): void
    {
        $this->ledgerIngredientId = $id;
        $this->showLedger = true;
    }

    public function render()
    {
        $ingredients = Ingredient::query()->orderBy('name')->get();

        return view('livewire.setup.inventory-manager', [
            'ingredients' => $ingredients,
            'lowStockCount' => app(InventoryService::class)->getLowStockCount(),
            'ledgerIngredient' => $this->ledgerIngredientId ? Ingredient::query()->find($this->ledgerIngredientId) : null,
            'ledger' => $this->ledgerIngredientId
                ? InventoryTransaction::query()->with(['user', 'order'])->where('ingredient_id', $this->ledgerIngredientId)->latest('id')->limit(100)->get()
                : collect(),
        ]);
    }

    private function resetIngredientForm(): void
    {
        $this->reset(['ingredientId', 'sku', 'name', 'unit']);
        $this->current_stock = '0';
        $this->reorder_level = '0';
        $this->unit_cost = '0';
        $this->is_active = true;
        $this->resetValidation();
    }
}
