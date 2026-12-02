<?php

declare(strict_types=1);

namespace App\Livewire\Setup;

use App\Livewire\Setup\Concerns\GuardsSetupAccess;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\Modifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Menu Items')]
class MenuItemManager extends Component
{
    use GuardsSetupAccess;
    use WithFileUploads;
    use WithPagination;

    public string $search = '';

    public string $categoryFilter = '';

    public string $availabilityFilter = 'all';

    public bool $showModal = false;

    public ?int $editingId = null;

    public $category_id = '';

    public string $sku = '';

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public $price = '';

    public $cost_price = '';

    public string $prep_station = 'hot_kitchen';

    public $prep_time_minutes = 10;

    public bool $is_available = true;

    public bool $is_featured = false;

    public $sort_order = 0;

    public $photo = null;

    public ?string $existingImagePath = null;

    /** @var array<int, array{attached: bool, is_required: bool, max_selections: int}> */
    public array $selectedModifiers = [];

    /** @var array<int, array{ingredient_id: int|string|null, quantity_required: float|string}> */
    public array $recipeRows = [];

    public function updatedName(): void
    {
        if ($this->editingId === null) {
            $this->slug = Str::slug($this->name);
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedAvailabilityFilter(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showModal = true;
        $this->resetValidation();
    }

    public function editItem(int $menuItemId): void
    {
        $menuItem = MenuItem::query()
            ->with(['modifiers', 'recipes'])
            ->findOrFail($menuItemId);

        $this->editingId = $menuItem->id;
        $this->category_id = $menuItem->category_id;
        $this->sku = $menuItem->sku;
        $this->name = $menuItem->name;
        $this->slug = $menuItem->slug;
        $this->description = (string) $menuItem->description;
        $this->price = (string) $menuItem->price;
        $this->cost_price = (string) $menuItem->cost_price;
        $this->prep_station = $menuItem->prep_station;
        $this->prep_time_minutes = $menuItem->prep_time_minutes;
        $this->is_available = $menuItem->is_available;
        $this->is_featured = $menuItem->is_featured;
        $this->sort_order = $menuItem->sort_order;
        $this->existingImagePath = $menuItem->image_path;
        $this->photo = null;
        $this->selectedModifiers = $this->modifierState($menuItem);
        $this->recipeRows = $menuItem->recipes
            ->map(fn ($recipe): array => [
                'ingredient_id' => $recipe->ingredient_id,
                'quantity_required' => (float) $recipe->quantity_required,
            ])
            ->values()
            ->all();
        $this->showModal = true;
        $this->resetValidation();
    }

    public function saveItem(): void
    {
        $menuItem = $this->editingId === null
            ? null
            : MenuItem::query()->findOrFail($this->editingId);

        $validated = $this->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'sku' => [
                'required',
                'string',
                'max:50',
                Rule::unique('menu_items', 'sku')->ignore($menuItem?->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'slug' => [
                'required',
                'string',
                'max:170',
                'alpha_dash',
                Rule::unique('menu_items', 'slug')->ignore($menuItem?->id),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999.99'],
            'cost_price' => ['required', 'numeric', 'min:0', 'max:99999.99'],
            'prep_station' => ['required', 'in:kitchen,hot_kitchen,bar,dessert'],
            'prep_time_minutes' => ['required', 'integer', 'min:1', 'max:180'],
            'is_available' => ['boolean'],
            'is_featured' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'selectedModifiers.*.attached' => ['boolean'],
            'selectedModifiers.*.is_required' => ['boolean'],
            'selectedModifiers.*.max_selections' => ['integer', 'min:1', 'max:50'],
            'recipeRows.*.ingredient_id' => ['nullable', 'integer', 'exists:ingredients,id'],
            'recipeRows.*.quantity_required' => ['nullable', 'numeric', 'min:0', 'max:999999.9999'],
        ]);

        $oldValues = $menuItem === null ? null : $this->snapshot($menuItem);

        DB::transaction(function () use ($validated, &$menuItem): void {
            $attributes = [
                'category_id' => (int) $validated['category_id'],
                'sku' => $validated['sku'],
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => filled($validated['description']) ? $validated['description'] : null,
                'price' => $validated['price'],
                'cost_price' => $validated['cost_price'],
                'prep_station' => $validated['prep_station'],
                'prep_time_minutes' => (int) $validated['prep_time_minutes'],
                'is_available' => (bool) $validated['is_available'],
                'is_featured' => (bool) $validated['is_featured'],
                'sort_order' => (int) $validated['sort_order'],
            ];

            if ($this->photo !== null) {
                $newPath = $this->photo->store('menu-items', 'public');

                if ($menuItem?->image_path) {
                    Storage::disk('public')->delete($menuItem->image_path);
                }

                $attributes['image_path'] = $newPath;
            }

            if ($menuItem === null) {
                $menuItem = MenuItem::query()->create($attributes);
            } else {
                $menuItem->fill($attributes)->save();
            }

            $menuItem->modifiers()->sync($this->pivotPayload());
            $menuItem->recipes()->delete();

            foreach ($this->normalizedRecipeRows() as $ingredientId => $quantity) {
                $menuItem->recipes()->create([
                    'ingredient_id' => $ingredientId,
                    'quantity_required' => $quantity,
                ]);
            }
        });

        $action = $oldValues === null ? 'menu_item.created' : 'menu_item.updated';

        AuditLog::record($action, $menuItem, $oldValues, $this->snapshot($menuItem));

        $this->showModal = false;
        $this->resetForm();
        session()->flash('status', $oldValues === null ? 'Menu item created.' : 'Menu item updated.');
    }

    public function toggleAvailability(int $menuItemId): void
    {
        $menuItem = MenuItem::query()->findOrFail($menuItemId);
        $oldValues = ['is_available' => $menuItem->is_available];

        $menuItem->forceFill(['is_available' => ! $menuItem->is_available])->save();

        AuditLog::record(
            'menu_item.availability_toggled',
            $menuItem,
            $oldValues,
            ['is_available' => $menuItem->is_available],
        );

        session()->flash('status', $menuItem->is_available ? 'Menu item marked available.' : 'Menu item marked unavailable.');
    }

    public function toggleFeatured(int $menuItemId): void
    {
        $menuItem = MenuItem::query()->findOrFail($menuItemId);
        $oldValues = ['is_featured' => $menuItem->is_featured];

        $menuItem->forceFill(['is_featured' => ! $menuItem->is_featured])->save();

        AuditLog::record(
            'menu_item.featured_toggled',
            $menuItem,
            $oldValues,
            ['is_featured' => $menuItem->is_featured],
        );

        session()->flash('status', $menuItem->is_featured ? 'Menu item featured.' : 'Menu item removed from featured.');
    }

    public function deleteItem(int $menuItemId): void
    {
        $menuItem = MenuItem::query()->findOrFail($menuItemId);
        $oldValues = $this->snapshot($menuItem);

        $menuItem->delete();

        AuditLog::record('menu_item.deleted', $menuItem, $oldValues, null);

        session()->flash('status', 'Menu item deleted.');
    }

    public function addRecipeRow(): void
    {
        $this->recipeRows[] = [
            'ingredient_id' => '',
            'quantity_required' => '',
        ];
    }

    public function removeRecipeRow(int $index): void
    {
        if (! array_key_exists($index, $this->recipeRows)) {
            return;
        }

        unset($this->recipeRows[$index]);
        $this->recipeRows = array_values($this->recipeRows);
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    public function render()
    {
        $menuItems = MenuItem::query()
            ->with(['category', 'modifiers'])
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.str_replace(['%', '_'], ['[%]', '[_]'], trim($this->search)).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhere('sku', 'like', $term)
                        ->orWhere('slug', 'like', $term);
                });
            })
            ->when($this->categoryFilter !== '', fn (Builder $query): Builder => $query->where('category_id', (int) $this->categoryFilter))
            ->when($this->availabilityFilter === 'available', fn (Builder $query): Builder => $query->where('is_available', true))
            ->when($this->availabilityFilter === 'unavailable', fn (Builder $query): Builder => $query->where('is_available', false))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(12);

        return view('livewire.setup.menu-item-manager', [
            'menuItems' => $menuItems,
            'categories' => Category::query()->orderBy('sort_order')->orderBy('name')->get(),
            'modifierGroups' => Modifier::query()
                ->orderBy('group_name')
                ->orderBy('name')
                ->get()
                ->groupBy('group_name'),
            'ingredients' => Ingredient::query()->where('is_active', true)->orderBy('name')->get(),
            'prepStations' => [
                'hot_kitchen' => 'Hot Kitchen',
                'kitchen' => 'Kitchen',
                'bar' => 'Bar / Drinks',
                'dessert' => 'Dessert',
            ],
        ]);
    }

    /**
     * @return array<int, array{attached: bool, is_required: bool, max_selections: int}>
     */
    private function modifierState(MenuItem $menuItem): array
    {
        $attached = $menuItem->modifiers->keyBy('id');

        return Modifier::query()
            ->orderBy('group_name')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(function (Modifier $modifier) use ($attached): array {
                $pivot = $attached->get($modifier->id)?->pivot;

                return [
                    $modifier->id => [
                        'attached' => $pivot !== null,
                        'is_required' => (bool) ($pivot?->is_required ?? false),
                        'max_selections' => (int) ($pivot?->max_selections ?? 1),
                    ],
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array{is_required: bool, max_selections: int}>
     */
    private function pivotPayload(): array
    {
        $payload = [];

        foreach ($this->selectedModifiers as $modifierId => $config) {
            if (! (bool) ($config['attached'] ?? false)) {
                continue;
            }

            $payload[(int) $modifierId] = [
                'is_required' => (bool) ($config['is_required'] ?? false),
                'max_selections' => max(1, min(50, (int) ($config['max_selections'] ?? 1))),
            ];
        }

        return $payload;
    }

    /**
     * @return array<int, float>
     */
    private function normalizedRecipeRows(): array
    {
        $rows = [];

        foreach ($this->recipeRows as $row) {
            $ingredientId = (int) ($row['ingredient_id'] ?? 0);
            $quantity = round((float) ($row['quantity_required'] ?? 0), 4);

            if ($ingredientId <= 0 || $quantity <= 0 || array_key_exists($ingredientId, $rows)) {
                continue;
            }

            $rows[$ingredientId] = $quantity;
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(MenuItem $menuItem): array
    {
        return [
            'category_id' => $menuItem->category_id,
            'sku' => $menuItem->sku,
            'name' => $menuItem->name,
            'slug' => $menuItem->slug,
            'description' => $menuItem->description,
            'price' => (string) $menuItem->price,
            'cost_price' => (string) $menuItem->cost_price,
            'image_path' => $menuItem->image_path,
            'prep_station' => $menuItem->prep_station,
            'prep_time_minutes' => $menuItem->prep_time_minutes,
            'is_available' => $menuItem->is_available,
            'is_featured' => $menuItem->is_featured,
            'sort_order' => $menuItem->sort_order,
        ];
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId',
            'category_id',
            'sku',
            'name',
            'slug',
            'description',
            'price',
            'cost_price',
            'photo',
            'existingImagePath',
            'selectedModifiers',
            'recipeRows',
        ]);

        $this->category_id = Category::query()->active()->ordered()->value('id') ?? '';
        $this->price = '0.00';
        $this->cost_price = '0.00';
        $this->prep_station = 'hot_kitchen';
        $this->prep_time_minutes = 10;
        $this->is_available = true;
        $this->is_featured = false;
        $this->sort_order = 0;
        $this->selectedModifiers = $this->modifierState(new MenuItem);
        $this->recipeRows = [];
        $this->resetValidation();
    }
}
