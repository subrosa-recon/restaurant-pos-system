<?php

declare(strict_types=1);

namespace App\Livewire\Orders;

use App\Enums\OrderStatus;
use App\Enums\StaffRole;
use App\Livewire\Concerns\GuardsStaffRoles;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Table Floor & Service')]
class TableFloorBoard extends Component
{
    use GuardsStaffRoles;

    public string $zoneFilter = 'all';

    public string $statusFilter = 'all';

    #[Locked]
    public ?int $waiterTableId = null;

    #[Locked]
    public array $cart = [];

    public ?int $customizingItemId = null;

    public array $selectedModifiers = [];

    public int $quantity = 1;

    public string $itemNotes = '';

    public string $specialInstructions = '';

    public ?int $transferringOrderId = null;

    public ?int $targetTableId = null;

    protected function allowedStaffRoles(): array
    {
        return [StaffRole::SUPER_ADMIN, StaffRole::MANAGER, StaffRole::CASHIER, StaffRole::WAITER];
    }

    public function openWaiterOrderModal(int $tableId): void
    {
        $table = DiningTable::query()->findOrFail($tableId);
        abort_unless($table->is_active && $table->status !== 'maintenance', 404);
        $this->waiterTableId = $table->id;
        $this->cart = [];
        $this->specialInstructions = '';
        $this->customizingItemId = null;
        $this->resetValidation();
    }

    public function customizeItem(int $itemId): void
    {
        $item = MenuItem::query()->with('modifiers')->available()->findOrFail($itemId);
        $this->customizingItemId = $item->id;
        $this->selectedModifiers = [];
        $this->quantity = 1;
        $this->itemNotes = '';
    }

    public function toggleModifier(int $modifierId): void
    {
        $item = MenuItem::query()->with('modifiers')->findOrFail($this->customizingItemId);
        abort_unless($item->modifiers->contains('id', $modifierId), 404);
        $ids = array_map('intval', $this->selectedModifiers);
        $this->selectedModifiers = in_array($modifierId, $ids, true)
            ? array_values(array_diff($ids, [$modifierId]))
            : [...$ids, $modifierId];
    }

    public function addItemToWaiterCart(): void
    {
        $item = MenuItem::query()->with('modifiers')->available()->findOrFail($this->customizingItemId);
        $validated = $this->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'itemNotes' => ['nullable', 'string', 'max:255'],
        ]);
        $selected = collect($this->selectedModifiers)
            ->map(fn ($id) => $item->modifiers->firstWhere('id', (int) $id))
            ->filter()
            ->values();
        foreach ($item->modifiers->groupBy('group_name') as $groupName => $group) {
            $count = $selected->where('group_name', $groupName)->count();
            if ($group->contains(fn ($modifier) => (bool) $modifier->pivot->is_required) && $count === 0) {
                $this->addError('selectedModifiers', "Choose an option for {$groupName}.");

                return;
            }
            $max = (int) $group->max(fn ($modifier) => (int) ($modifier->pivot->max_selections ?? 1));
            if ($max > 0 && $count > $max) {
                $this->addError('selectedModifiers', "Choose no more than {$max} option(s) for {$groupName}.");

                return;
            }
        }

        $line = [
            'menu_item_id' => $item->id,
            'name' => $item->name,
            'price' => (float) $item->price,
            'quantity' => (int) $validated['quantity'],
            'modifier_ids' => $selected->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
            'modifiers' => $selected->map(fn ($modifier) => [
                'name' => $modifier->name,
                'price' => (float) $modifier->price_delta,
            ])->values()->all(),
            'notes' => trim($this->itemNotes),
        ];
        $key = md5($item->id.'|'.implode(',', $line['modifier_ids']).'|'.$line['notes']);
        if (isset($this->cart[$key])) {
            $line['quantity'] += $this->cart[$key]['quantity'];
        }
        $this->cart[$key] = $line;
        $this->customizingItemId = null;
    }

    public function removeWaiterCartLine(string $key): void
    {
        unset($this->cart[$key]);
    }

    public function submitWaiterOrder(): void
    {
        $this->validate([
            'waiterTableId' => ['required', 'integer'],
            'specialInstructions' => ['nullable', 'string', 'max:500'],
        ]);
        $cartLines = collect($this->cart)->map(static fn (array $line): array => [
            'menu_item_id' => $line['menu_item_id'],
            'quantity' => $line['quantity'],
            'modifier_ids' => $line['modifier_ids'],
            'notes' => $line['notes'],
        ])->values()->all();
        $order = app(OrderWorkflowService::class)->createWaiterTableOrder(
            DiningTable::query()->findOrFail($this->waiterTableId),
            $cartLines,
            $this->actor(),
            filled($this->specialInstructions) ? $this->specialInstructions : null,
        );
        $this->closeWaiterModal();
        session()->flash('status', "Order {$order->order_number} sent to kitchen.");
    }

    public function closeWaiterModal(): void
    {
        $this->waiterTableId = null;
        $this->cart = [];
        $this->customizingItemId = null;
        $this->selectedModifiers = [];
        $this->specialInstructions = '';
        $this->resetValidation();
    }

    public function openTransferModal(int $orderId): void
    {
        $order = Order::query()->findOrFail($orderId);
        abort_unless($order->order_type->value === 'dine_in' && ! $order->status->isTerminal(), 404);
        $this->transferringOrderId = $order->id;
        $this->targetTableId = null;
        $this->resetValidation();
    }

    public function submitTransfer(): void
    {
        $validated = $this->validate(['targetTableId' => ['required', 'integer']]);
        $order = Order::query()->findOrFail($this->transferringOrderId);
        app(OrderWorkflowService::class)->transferOrderTable(
            $order,
            DiningTable::query()->findOrFail($validated['targetTableId']),
            $this->actor(),
        );
        $this->transferringOrderId = null;
        $this->targetTableId = null;
        session()->flash('status', 'Order transferred to the selected table.');
    }

    public function clearTable(int $tableId): void
    {
        app(OrderWorkflowService::class)->clearTable(DiningTable::query()->findOrFail($tableId), $this->actor());
        session()->flash('status', 'Table cleared and set to available.');
    }

    public function render()
    {
        $tables = DiningTable::query()
            ->where('is_active', true)
            ->with(['orders' => function ($query): void {
                $query->whereNotIn('status', [OrderStatus::COMPLETED->value, OrderStatus::CANCELLED->value])
                    ->with(['items', 'creator'])
                    ->orderByDesc('created_at');
            }])
            ->when($this->zoneFilter !== 'all', fn (Builder $query): Builder => $query->where('zone', $this->zoneFilter))
            ->when($this->statusFilter === 'available', fn (Builder $query): Builder => $query->where('status', 'available'))
            ->when($this->statusFilter === 'occupied', fn (Builder $query): Builder => $query->where('status', 'occupied'))
            ->when($this->statusFilter === 'maintenance', fn (Builder $query): Builder => $query->where('status', 'maintenance'))
            ->orderBy('zone')->orderBy('table_number')->get();

        $editingItem = $this->customizingItemId
            ? MenuItem::query()->with('modifiers')->find($this->customizingItemId)
            : null;

        return view('livewire.orders.table-floor-board', [
            'tableGroups' => $tables->groupBy('zone'),
            'zones' => DiningTable::query()->where('is_active', true)->distinct()->orderBy('zone')->pluck('zone'),
            'menuItems' => MenuItem::query()->available()->with('category')->orderBy('sort_order')->orderBy('name')->get(),
            'categories' => Category::query()->active()->ordered()->get(),
            'editingItem' => $editingItem,
            'transferTargets' => DiningTable::query()
                ->where('is_active', true)
                ->where('status', '!=', 'maintenance')
                ->when($this->transferringOrderId, function (Builder $query): void {
                    $oldId = Order::query()->whereKey($this->transferringOrderId)->value('dining_table_id');
                    $query->where('id', '!=', $oldId);
                })
                ->orderBy('table_number')->get(),
            'transferOrder' => $this->transferringOrderId ? Order::query()->find($this->transferringOrderId) : null,
        ]);
    }

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
