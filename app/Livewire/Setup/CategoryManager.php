<?php

declare(strict_types=1);

namespace App\Livewire\Setup;

use App\Livewire\Setup\Concerns\GuardsSetupAccess;
use App\Models\AuditLog;
use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Menu Categories')]
class CategoryManager extends Component
{
    use GuardsSetupAccess;

    public string $search = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public int $sort_order = 0;

    public bool $is_active = true;

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showModal = true;
        $this->resetValidation();
    }

    public function editCategory(int $categoryId): void
    {
        $category = Category::query()->findOrFail($categoryId);

        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->slug = $category->slug;
        $this->description = (string) $category->description;
        $this->sort_order = $category->sort_order;
        $this->is_active = $category->is_active;
        $this->showModal = true;
        $this->resetValidation();
    }

    public function updatedName(): void
    {
        if ($this->editingId === null) {
            $this->slug = Str::slug($this->name);
        }
    }

    public function saveCategory(): void
    {
        $category = $this->editingId === null
            ? null
            : Category::query()->findOrFail($this->editingId);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => [
                'required',
                'string',
                'max:120',
                'alpha_dash',
                Rule::unique('categories', 'slug')->ignore($category?->id),
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
        ]);

        $oldValues = $category === null ? null : $this->snapshot($category);

        if ($category === null) {
            $category = Category::query()->create([
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => filled($validated['description']) ? $validated['description'] : null,
                'sort_order' => (int) $validated['sort_order'],
                'is_active' => (bool) $validated['is_active'],
            ]);
            $action = 'category.created';
            $message = 'Category created.';
        } else {
            $category->fill([
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => filled($validated['description']) ? $validated['description'] : null,
                'sort_order' => (int) $validated['sort_order'],
                'is_active' => (bool) $validated['is_active'],
            ])->save();
            $action = 'category.updated';
            $message = 'Category updated.';
        }

        AuditLog::record($action, $category, $oldValues, $this->snapshot($category));

        $this->showModal = false;
        $this->resetForm();
        session()->flash('status', $message);
    }

    public function toggleActive(int $categoryId): void
    {
        $category = Category::query()->findOrFail($categoryId);
        $oldValues = ['is_active' => $category->is_active];

        $category->forceFill(['is_active' => ! $category->is_active])->save();

        AuditLog::record(
            'category.status_toggled',
            $category,
            $oldValues,
            ['is_active' => $category->is_active],
        );

        session()->flash('status', $category->is_active ? 'Category activated.' : 'Category deactivated.');
    }

    public function deleteCategory(int $categoryId): void
    {
        $category = Category::query()->findOrFail($categoryId);

        if ($category->menuItems()->count() > 0) {
            $message = 'Cannot delete category while active menu items are assigned to it.';

            $this->addError('category', $message);
            session()->flash('error', $message);

            return;
        }

        $oldValues = $this->snapshot($category);

        $category->delete();

        AuditLog::record('category.deleted', $category, $oldValues, null);

        session()->flash('status', 'Category deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    public function render()
    {
        $categories = Category::query()
            ->withCount('menuItems')
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.str_replace(['%', '_'], ['[%]', '[_]'], trim($this->search)).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhere('slug', 'like', $term);
                });
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('livewire.setup.category-manager', [
            'categories' => $categories,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Category $category): array
    {
        return [
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'sort_order' => $category->sort_order,
            'is_active' => $category->is_active,
        ];
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'slug', 'description']);
        $this->sort_order = 0;
        $this->is_active = true;
        $this->resetValidation();
    }
}
