<?php

declare(strict_types=1);

namespace App\Livewire\Kitchen;

use App\Enums\OrderStatus;
use App\Enums\StaffRole;
use App\Livewire\Concerns\GuardsStaffRoles;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\OrderWorkflowService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.kds')]
#[Title('Kitchen Display System (KDS)')]
class KitchenDisplay extends Component
{
    use GuardsStaffRoles;

    public string $stationFilter = 'all';

    public int $lastKnownConfirmedCount = 0;

    public bool $showRecallDrawer = false;

    protected function allowedStaffRoles(): array
    {
        return [StaffRole::SUPER_ADMIN, StaffRole::MANAGER, StaffRole::KITCHEN];
    }

    public function mount(): void
    {
        $this->lastKnownConfirmedCount = $this->confirmedCount();
    }

    public function refreshTickets(): void
    {
        $currentCount = $this->confirmedCount();
        if ($currentCount > $this->lastKnownConfirmedCount) {
            $this->dispatch('kds-new-ticket');
        }
        $this->lastKnownConfirmedCount = $currentCount;
    }

    public function toggleItem(int $orderItemId): void
    {
        $item = OrderItem::query()->with('order')->findOrFail($orderItemId);
        abort_unless($item->order !== null && in_array($item->order->status, [
            OrderStatus::CONFIRMED,
            OrderStatus::PREPARING,
            OrderStatus::READY,
        ], true), 404);
        app(OrderWorkflowService::class)->toggleItemKitchenStatus($item, $this->actor());
    }

    public function startTicket(int $orderId): void
    {
        app(OrderWorkflowService::class)->transitionOrderStatus(
            Order::query()->findOrFail($orderId),
            OrderStatus::PREPARING,
            $this->actor(),
        );
    }

    public function bumpTicket(int $orderId): void
    {
        app(OrderWorkflowService::class)->transitionOrderStatus(
            Order::query()->findOrFail($orderId),
            OrderStatus::READY,
            $this->actor(),
        );
    }

    public function recallTicket(int $orderId): void
    {
        app(OrderWorkflowService::class)->recallBumpedOrder(
            Order::query()->findOrFail($orderId),
            $this->actor(),
        );
        $this->showRecallDrawer = false;
    }

    public function render()
    {
        $orders = Order::query()
            ->whereIn('status', [
                OrderStatus::CONFIRMED->value,
                OrderStatus::PREPARING->value,
                OrderStatus::READY->value,
            ])
            ->with(['items.menuItem', 'items.modifiers', 'diningTable'])
            ->orderBy('confirmed_at')
            ->orderBy('id')
            ->get();

        $tickets = $orders->map(function (Order $order): array {
            $items = $order->items->filter(fn (OrderItem $item): bool => $this->matchesStation($item))->values();

            return ['order' => $order, 'items' => $items];
        })->filter(static fn (array $ticket): bool => $ticket['items']->isNotEmpty())->values();

        $recentlyBumped = Order::query()
            ->where('status', OrderStatus::READY->value)
            ->whereNotNull('prepared_at')
            ->where('prepared_at', '>=', now()->subMinutes(30))
            ->with(['items.menuItem', 'items.modifiers', 'diningTable'])
            ->orderByDesc('prepared_at')
            ->get()
            ->map(fn (Order $order): array => [
                'order' => $order,
                'items' => $order->items->filter(fn (OrderItem $item): bool => $this->matchesStation($item))->values(),
            ])
            ->filter(static fn (array $ticket): bool => $ticket['items']->isNotEmpty())
            ->values();

        return view('livewire.kitchen.kitchen-display', [
            'tickets' => $tickets,
            'recentlyBumped' => $recentlyBumped,
            'stationOptions' => [
                'all' => 'All Stations',
                'kitchen' => 'Kitchen',
                'bar' => 'Bar',
                'dessert' => 'Dessert',
            ],
            'stationLabel' => $this->stationFilter === 'all'
                ? 'All Stations'
                : ($this->stationOptions()[$this->stationFilter] ?? 'All Stations'),
            'station' => $this->stationFilter === 'all'
                ? 'All Stations'
                : ($this->stationOptions()[$this->stationFilter] ?? 'All Stations'),
        ]);
    }

    private function confirmedCount(): int
    {
        return Order::query()->where('status', OrderStatus::CONFIRMED->value)->count();
    }

    private function matchesStation(OrderItem $item): bool
    {
        if ($this->stationFilter === 'all') {
            return true;
        }
        $station = (string) $item->menuItem?->prep_station;
        if ($this->stationFilter === 'kitchen') {
            return in_array($station, ['kitchen', 'hot_kitchen'], true);
        }

        return $station === $this->stationFilter;
    }

    /**
     * @return array<string, string>
     */
    private function stationOptions(): array
    {
        return ['kitchen' => 'Kitchen', 'bar' => 'Bar', 'dessert' => 'Dessert'];
    }

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
