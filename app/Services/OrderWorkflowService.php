<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PosShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderWorkflowService
{
    public function __construct(
        private readonly OrderPricingService $pricingService,
        private readonly PinOverrideService $pinOverrideService,
        private readonly OrderSubmissionService $submissionService,
        private readonly InventoryService $inventoryService,
    ) {}

    public function transitionOrderStatus(
        Order $order,
        OrderStatus $targetStatus,
        User $actor,
        ?string $cancellationReason = null,
        ?string $managerPin = null,
    ): Order {
        $result = DB::transaction(function () use ($order, $targetStatus, $actor, $cancellationReason, $managerPin): ?Order {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $oldStatus = $lockedOrder->status;
            $allowed = match ($oldStatus) {
                OrderStatus::PENDING_CONFIRMATION => [OrderStatus::CONFIRMED, OrderStatus::CANCELLED],
                OrderStatus::CONFIRMED => [OrderStatus::PREPARING, OrderStatus::READY, OrderStatus::CANCELLED],
                OrderStatus::PREPARING => [OrderStatus::READY, OrderStatus::CANCELLED],
                OrderStatus::READY => [OrderStatus::SERVED, OrderStatus::COMPLETED, OrderStatus::CANCELLED],
                OrderStatus::SERVED => [OrderStatus::COMPLETED],
                OrderStatus::COMPLETED, OrderStatus::CANCELLED => [],
            };

            if ($allowed === []) {
                throw ValidationException::withMessages(['status' => 'Terminal orders cannot change status.']);
            }
            if (! in_array($targetStatus, $allowed, true)) {
                throw ValidationException::withMessages(['status' => "Cannot move an order from {$oldStatus->label()} to {$targetStatus->label()}."]);
            }

            if ($targetStatus === OrderStatus::CANCELLED) {
                $reason = trim((string) $cancellationReason);
                if ($reason === '') {
                    throw ValidationException::withMessages(['cancellationReason' => 'A cancellation reason is required.']);
                }
                if (in_array($lockedOrder->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIALLY_PAID], true)) {
                    throw ValidationException::withMessages(['status' => 'Orders with a payment must be refunded through the POS workflow.']);
                }
                if (
                    in_array($oldStatus, [OrderStatus::PREPARING, OrderStatus::READY], true)
                    && ! $actor->isManagement()
                ) {
                    $authorizer = filled($managerPin)
                        ? $this->pinOverrideService->verifyManagerPin($managerPin, "cancel_in_progress_order:{$lockedOrder->order_number}", $actor)
                        : null;
                    if ($authorizer === null) {
                        // No order mutation occurred. Commit the failed override audit and any database-backed rate limit.
                        return null;
                    }
                }

                $lockedOrder->cancelled_at = now();
                $lockedOrder->cancellation_reason = $reason;
                $lockedOrder->payment_status = PaymentStatus::VOIDED;
                $this->inventoryService->restockForOrder($lockedOrder, $actor->id);
            }

            if ($targetStatus === OrderStatus::CONFIRMED) {
                $lockedOrder->confirmed_at = now();
                $this->updateKitchenStatuses($lockedOrder, ['pending'], 'queued');
                $this->inventoryService->deductForOrder($lockedOrder, $actor->id);
            }
            if ($targetStatus === OrderStatus::PREPARING) {
                $lockedOrder->confirmed_at ??= now();
                $this->updateKitchenStatuses($lockedOrder, ['queued'], 'preparing');
            }
            if ($targetStatus === OrderStatus::READY) {
                $lockedOrder->prepared_at = now();
                $this->updateKitchenStatuses($lockedOrder, ['queued', 'preparing', 'ready', 'pending'], 'ready');
            }
            if ($targetStatus === OrderStatus::SERVED) {
                $lockedOrder->served_at = now();
            }
            if ($targetStatus === OrderStatus::COMPLETED) {
                if ($lockedOrder->payment_status !== PaymentStatus::PAID) {
                    throw ValidationException::withMessages(['status' => 'Order must be fully paid in POS before marking as Completed.']);
                }
                $lockedOrder->completed_at = now();
            }

            $lockedOrder->status = $targetStatus;
            $lockedOrder->save();

            if (in_array($targetStatus, [OrderStatus::COMPLETED, OrderStatus::CANCELLED], true)) {
                $this->releaseTableIfClear($lockedOrder);
            }

            AuditLog::record(
                'order.status_changed',
                $lockedOrder,
                ['status' => $oldStatus->value],
                ['status' => $targetStatus->value, 'reason' => $cancellationReason],
                $actor->id,
            );

            return $lockedOrder->fresh(['items.modifiers', 'diningTable']);
        });

        if ($result === null) {
            throw ValidationException::withMessages(['managerPin' => 'A valid manager 6-digit PIN is required. After too many attempts, wait five minutes.']);
        }

        return $result;
    }

    public function toggleItemKitchenStatus(OrderItem $item, User $actor): OrderItem
    {
        return DB::transaction(function () use ($item, $actor): OrderItem {
            $lockedItem = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::query()->whereKey($lockedItem->order_id)->lockForUpdate()->firstOrFail();

            $nextStatus = match ($lockedItem->kitchen_status) {
                'queued' => 'preparing',
                'preparing' => 'ready',
                'ready' => 'preparing',
                default => 'preparing',
            };
            $lockedItem->forceFill(['kitchen_status' => $nextStatus])->save();

            $items = $lockedOrder->items()->get();
            if ($nextStatus === 'preparing' && $lockedOrder->status === OrderStatus::CONFIRMED) {
                $lockedOrder->status = OrderStatus::PREPARING;
                $lockedOrder->confirmed_at ??= now();
            }
            if ($nextStatus === 'preparing' && $lockedOrder->status === OrderStatus::READY) {
                $lockedOrder->status = OrderStatus::PREPARING;
                $lockedOrder->prepared_at = null;
            }
            if ($items->isNotEmpty() && $items->every(static fn (OrderItem $orderItem): bool => $orderItem->kitchen_status === 'ready')
                && in_array($lockedOrder->status, [OrderStatus::CONFIRMED, OrderStatus::PREPARING], true)) {
                $lockedOrder->status = OrderStatus::READY;
                $lockedOrder->prepared_at = now();
            }
            $lockedOrder->save();

            AuditLog::record(
                'kds.item_status_updated',
                $lockedItem,
                null,
                ['kitchen_status' => $lockedItem->kitchen_status, 'order_status' => $lockedOrder->status->value],
                $actor->id,
            );

            return $lockedItem->fresh();
        });
    }

    public function recallBumpedOrder(Order $order, User $actor): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($lockedOrder->status !== OrderStatus::READY) {
                throw ValidationException::withMessages(['order' => 'Only ready tickets can be recalled.']);
            }
            $lockedOrder->status = OrderStatus::PREPARING;
            $lockedOrder->prepared_at = null;
            $lockedOrder->save();
            $this->updateKitchenStatuses($lockedOrder, ['queued', 'preparing', 'ready', 'pending'], 'preparing');

            AuditLog::record('kds.ticket_recalled', $lockedOrder, null, ['order_number' => $lockedOrder->order_number], $actor->id);

            return $lockedOrder->fresh(['items.modifiers', 'diningTable']);
        });
    }

    /**
     * @param  array<int, array{menu_item_id: int, quantity: int, modifier_ids?: array<int, int>, notes?: ?string}>  $cartLines
     */
    public function createWaiterTableOrder(
        DiningTable $table,
        array $cartLines,
        User $waiter,
        ?string $specialInstructions = null,
    ): Order {
        if ($cartLines === []) {
            throw ValidationException::withMessages(['cart' => 'Add at least one item to the waiter order.']);
        }

        return DB::transaction(function () use ($table, $cartLines, $waiter, $specialInstructions): Order {
            $lockedTable = DiningTable::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();
            if (! $lockedTable->is_active || $lockedTable->status === 'maintenance') {
                throw ValidationException::withMessages(['table' => 'This table is inactive or under maintenance.']);
            }

            $order = $this->submissionService->createOrder(
                orderType: OrderType::DINE_IN,
                cartLines: $cartLines,
                diningTable: $lockedTable,
                customerName: null,
                specialInstructions: $specialInstructions,
                createdBy: $waiter,
                posShiftId: PosShift::query()->open()->latest('opened_at')->value('id'),
                initialStatus: OrderStatus::CONFIRMED,
                auditAction: 'order.created_waiter',
            );
            $this->inventoryService->deductForOrder($order, $waiter->id);

            return $order;
        });
    }

    public function transferOrderTable(Order $order, DiningTable $targetTable, User $actor): Order
    {
        return DB::transaction(function () use ($order, $targetTable, $actor): Order {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $lockedTarget = DiningTable::query()->whereKey($targetTable->id)->lockForUpdate()->firstOrFail();
            if ($lockedOrder->order_type !== OrderType::DINE_IN || $lockedOrder->status->isTerminal()) {
                throw ValidationException::withMessages(['order' => 'Only active dine-in orders can be transferred.']);
            }
            if (! $lockedTarget->is_active || $lockedTarget->status === 'maintenance') {
                throw ValidationException::withMessages(['targetTableId' => 'Choose an active table that is not under maintenance.']);
            }
            if ($lockedOrder->dining_table_id === $lockedTarget->id) {
                throw ValidationException::withMessages(['targetTableId' => 'The order is already assigned to this table.']);
            }

            $oldTable = $lockedOrder->dining_table_id
                ? DiningTable::query()->whereKey($lockedOrder->dining_table_id)->lockForUpdate()->first()
                : null;
            $oldTableId = $lockedOrder->dining_table_id;
            $lockedOrder->dining_table_id = $lockedTarget->id;
            $lockedOrder->save();
            $lockedTarget->forceFill(['status' => 'occupied'])->save();

            if ($oldTable !== null) {
                $hasOtherActive = Order::query()
                    ->where('dining_table_id', $oldTable->id)
                    ->where('id', '!=', $lockedOrder->id)
                    ->whereNotIn('status', [OrderStatus::COMPLETED->value, OrderStatus::CANCELLED->value])
                    ->exists();
                if (! $hasOtherActive) {
                    $oldTable->forceFill(['status' => 'available'])->save();
                }
            }

            AuditLog::record(
                'order.table_transferred',
                $lockedOrder,
                ['dining_table_id' => $oldTableId],
                ['dining_table_id' => $lockedTarget->id, 'table_number' => $lockedTarget->table_number],
                $actor->id,
            );

            return $lockedOrder->fresh(['items.modifiers', 'diningTable']);
        });
    }

    public function clearTable(DiningTable $table, User $actor): DiningTable
    {
        return DB::transaction(function () use ($table, $actor): DiningTable {
            $lockedTable = DiningTable::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();
            $activeCount = $lockedTable->orders()
                ->whereNotIn('status', [OrderStatus::COMPLETED->value, OrderStatus::CANCELLED->value])
                ->count();
            if ($activeCount > 0) {
                throw ValidationException::withMessages(['table' => 'Table cannot be cleared while active orders remain.']);
            }
            $oldStatus = $lockedTable->status;
            $lockedTable->forceFill(['status' => 'available'])->save();
            AuditLog::record(
                'dining_table.cleared',
                $lockedTable,
                ['status' => $oldStatus],
                ['status' => 'available'],
                $actor->id,
            );

            return $lockedTable->fresh();
        });
    }

    private function releaseTableIfClear(Order $order): void
    {
        if ($order->dining_table_id === null) {
            return;
        }
        $hasOtherNonTerminal = Order::query()
            ->where('dining_table_id', $order->dining_table_id)
            ->where('id', '!=', $order->id)
            ->whereNotIn('status', [OrderStatus::COMPLETED->value, OrderStatus::CANCELLED->value])
            ->exists();
        if (! $hasOtherNonTerminal) {
            $table = DiningTable::query()->whereKey($order->dining_table_id)->lockForUpdate()->first();
            $table?->forceFill(['status' => 'available'])->save();
        }
    }

    /**
     * Lock affected item rows before advancing their kitchen state.
     *
     * @param  list<string>  $fromStatuses
     */
    private function updateKitchenStatuses(Order $order, array $fromStatuses, string $toStatus): void
    {
        $items = $order->items()->whereIn('kitchen_status', $fromStatuses)->lockForUpdate()->get();

        foreach ($items as $item) {
            $item->forceFill(['kitchen_status' => $toStatus])->save();
        }
    }
}
