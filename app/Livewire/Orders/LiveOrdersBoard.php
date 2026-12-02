<?php

declare(strict_types=1);

namespace App\Livewire\Orders;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\StaffRole;
use App\Livewire\Concerns\GuardsStaffRoles;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Live Orders Control')]
class LiveOrdersBoard extends Component
{
    use GuardsStaffRoles;

    public string $statusFilter = 'active';

    public string $typeFilter = 'all';

    public string $search = '';

    public ?int $inspectedOrderId = null;

    public ?int $cancellingOrderId = null;

    public string $cancellationReason = '';

    public string $managerPin = '';

    protected function allowedStaffRoles(): array
    {
        return [StaffRole::SUPER_ADMIN, StaffRole::MANAGER, StaffRole::CASHIER, StaffRole::WAITER];
    }

    public function confirmOrder(int $orderId): void
    {
        app(OrderWorkflowService::class)->transitionOrderStatus(
            Order::query()->findOrFail($orderId),
            OrderStatus::CONFIRMED,
            $this->actor(),
        );
    }

    public function markServed(int $orderId): void
    {
        app(OrderWorkflowService::class)->transitionOrderStatus(
            Order::query()->findOrFail($orderId),
            OrderStatus::SERVED,
            $this->actor(),
        );
    }

    public function markCompleted(int $orderId): void
    {
        app(OrderWorkflowService::class)->transitionOrderStatus(
            Order::query()->findOrFail($orderId),
            OrderStatus::COMPLETED,
            $this->actor(),
        );
    }

    public function openCancelModal(int $orderId): void
    {
        $order = Order::query()->findOrFail($orderId);
        abort_unless(! $order->status->isTerminal(), 404);
        $this->cancellingOrderId = $order->id;
        $this->cancellationReason = '';
        $this->managerPin = '';
        $this->resetValidation();
    }

    public function submitCancellation(): void
    {
        try {
            $validated = $this->validate([
                'cancellationReason' => ['required', 'string', 'max:255'],
                'managerPin' => ['nullable', 'string', 'max:6'],
            ]);
        } finally {
            $this->managerPin = '';
        }
        $order = Order::query()->findOrFail($this->cancellingOrderId);
        app(OrderWorkflowService::class)->transitionOrderStatus(
            $order,
            OrderStatus::CANCELLED,
            $this->actor(),
            $validated['cancellationReason'],
            filled($validated['managerPin']) ? $validated['managerPin'] : null,
        );
        $this->cancellingOrderId = null;
        $this->cancellationReason = '';
        $this->managerPin = '';
        session()->flash('status', "Order {$order->order_number} cancelled.");
    }

    public function inspectOrder(int $orderId): void
    {
        $this->inspectedOrderId = Order::query()->whereKey($orderId)->exists() ? $orderId : null;
    }

    public function closeInspection(): void
    {
        $this->inspectedOrderId = null;
    }

    public function render()
    {
        $orders = $this->ordersQuery()->with(['items', 'diningTable'])->latest()->orderByDesc('id')->get();
        $inspectedOrder = $this->inspectedOrderId
            ? Order::query()->with('items.modifiers')->find($this->inspectedOrderId)
            : null;

        $statusCounts = Order::query()
            ->where(fn (Builder $query): Builder => $query
                ->where('status', '!=', OrderStatus::COMPLETED->value)
                ->orWhereDate('completed_at', today()))
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $count = static fn (OrderStatus $status): int => (int) $statusCounts->get($status->value, 0);

        $counts = [
            'active' => array_sum(array_map($count, OrderStatus::active())),
            'pending_confirmation' => $count(OrderStatus::PENDING_CONFIRMATION),
            'in_kitchen' => $count(OrderStatus::CONFIRMED) + $count(OrderStatus::PREPARING),
            'ready' => $count(OrderStatus::READY),
            'completed_today' => $count(OrderStatus::COMPLETED),
            'cancelled' => $count(OrderStatus::CANCELLED),
        ];

        return view('livewire.orders.live-orders-board', [
            'orders' => $orders,
            'inspectedOrder' => $inspectedOrder,
            'counts' => $counts,
            'statuses' => OrderStatus::cases(),
            'types' => OrderType::cases(),
            'refreshedAt' => now(),
        ]);
    }

    private function ordersQuery(): Builder
    {
        return Order::query()
            ->when($this->statusFilter === 'active', fn (Builder $query): Builder => $query->whereIn('status', [
                OrderStatus::PENDING_CONFIRMATION->value,
                OrderStatus::CONFIRMED->value,
                OrderStatus::PREPARING->value,
                OrderStatus::READY->value,
                OrderStatus::SERVED->value,
            ]))
            ->when($this->statusFilter === 'in_kitchen', fn (Builder $query): Builder => $query->whereIn('status', [
                OrderStatus::CONFIRMED->value,
                OrderStatus::PREPARING->value,
            ]))
            ->when($this->statusFilter === 'completed_today', fn (Builder $query): Builder => $query
                ->where('status', OrderStatus::COMPLETED->value)
                ->whereDate('completed_at', today()))
            ->when(in_array($this->statusFilter, [
                'pending_confirmation',
                'ready',
                'cancelled',
            ], true), fn (Builder $query): Builder => $query->where('status', $this->statusFilter))
            ->when($this->typeFilter !== 'all', fn (Builder $query): Builder => $query->where('order_type', $this->typeFilter))
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.str_replace(['%', '_'], ['[%]', '[_]'], trim($this->search)).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('order_number', 'like', $term)
                        ->orWhere('customer_name', 'like', $term)
                        ->orWhereHas('diningTable', fn (Builder $table): Builder => $table->where('table_number', 'like', $term));
                });
            });
    }

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
