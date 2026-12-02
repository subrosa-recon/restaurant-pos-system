<?php

declare(strict_types=1);

namespace App\Livewire\Setup;

use App\Livewire\Setup\Concerns\GuardsSetupAccess;
use App\Models\AuditLog;
use App\Models\Modifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Menu Modifiers')]
class ModifierManager extends Component
{
    use GuardsSetupAccess;

    public string $search = '';

    public string $groupFilter = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $group_name = '';

    public $price_delta = '0.00';

    public bool $is_active = true;

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showModal = true;
        $this->resetValidation();
    }

    public function editModifier(int $modifierId): void
    {
        $modifier = Modifier::query()->findOrFail($modifierId);

        $this->editingId = $modifier->id;
        $this->name = $modifier->name;
        $this->group_name = $modifier->group_name;
        $this->price_delta = (string) $modifier->price_delta;
        $this->is_active = $modifier->is_active;
        $this->showModal = true;
        $this->resetValidation();
    }

    public function saveModifier(): void
    {
        $modifier = $this->editingId === null
            ? null
            : Modifier::query()->findOrFail($this->editingId);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'group_name' => ['required', 'string', 'max:80'],
            'price_delta' => ['required', 'numeric', 'min:0', 'max:9999.99'],
            'is_active' => ['boolean'],
        ]);

        $oldValues = $modifier === null ? null : $this->snapshot($modifier);

        $attributes = [
            'name' => $validated['name'],
            'group_name' => $validated['group_name'],
            'price_delta' => $validated['price_delta'],
            'is_active' => (bool) $validated['is_active'],
        ];

        if ($modifier === null) {
            $modifier = Modifier::query()->create($attributes);
            $action = 'modifier.created';
            $message = 'Modifier created.';
        } else {
            $modifier->fill($attributes)->save();
            $action = 'modifier.updated';
            $message = 'Modifier updated.';
        }

        AuditLog::record($action, $modifier, $oldValues, $this->snapshot($modifier));

        $this->showModal = false;
        $this->resetForm();
        session()->flash('status', $message);
    }

    public function toggleActive(int $modifierId): void
    {
        $modifier = Modifier::query()->findOrFail($modifierId);
        $oldValues = ['is_active' => $modifier->is_active];

        $modifier->forceFill(['is_active' => ! $modifier->is_active])->save();

        AuditLog::record(
            'modifier.status_toggled',
            $modifier,
            $oldValues,
            ['is_active' => $modifier->is_active],
        );

        session()->flash('status', $modifier->is_active ? 'Modifier activated.' : 'Modifier deactivated.');
    }

    public function deleteModifier(int $modifierId): void
    {
        $modifier = Modifier::query()->findOrFail($modifierId);
        $attachedItems = $modifier->menuItems()->count();
        $oldValues = $this->snapshot($modifier);
        $oldValues['detached_menu_items'] = $attachedItems;

        DB::transaction(function () use ($modifier): void {
            $modifier->menuItems()->detach();
            $modifier->delete();
        });

        AuditLog::record('modifier.deleted', $modifier, $oldValues, null);

        session()->flash(
            'status',
            $attachedItems > 0
                ? 'Modifier deleted and detached from '.$attachedItems.' menu '.($attachedItems === 1 ? 'item' : 'items').'.'
                : 'Modifier deleted.',
        );
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    public function render()
    {
        $modifiers = Modifier::query()
            ->withCount('menuItems')
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.str_replace(['%', '_'], ['[%]', '[_]'], trim($this->search)).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhere('group_name', 'like', $term);
                });
            })
            ->when($this->groupFilter !== '', fn (Builder $query): Builder => $query->where('group_name', $this->groupFilter))
            ->orderBy('group_name')
            ->orderBy('name')
            ->get();

        return view('livewire.setup.modifier-manager', [
            'modifiers' => $modifiers,
            'groups' => Modifier::query()->distinct()->orderBy('group_name')->pluck('group_name'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Modifier $modifier): array
    {
        return [
            'name' => $modifier->name,
            'group_name' => $modifier->group_name,
            'price_delta' => (string) $modifier->price_delta,
            'is_active' => $modifier->is_active,
        ];
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'group_name', 'price_delta']);
        $this->price_delta = '0.00';
        $this->is_active = true;
        $this->resetValidation();
    }
}
