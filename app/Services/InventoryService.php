<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\InventoryTransaction;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function deductForOrder(Order $order, ?int $actorId = null): void
    {
        DB::transaction(function () use ($order, $actorId): void {
            Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (InventoryTransaction::query()->where('order_id', $order->id)->where('type', 'sale_deduction')->exists()) {
                return;
            }
            $order->loadMissing('items.menuItem.recipes');
            $needed = [];
            foreach ($order->items as $item) {
                foreach ($item->menuItem?->recipes ?? [] as $recipe) {
                    $id = (int) $recipe->ingredient_id;
                    $needed[$id] = round(($needed[$id] ?? 0) + (float) $recipe->quantity_required * (int) $item->quantity, 4);
                }
            }
            if ($needed === []) {
                return;
            }
            $ingredients = Ingredient::query()->whereIn('id', array_keys($needed))->orderBy('id')->lockForUpdate()->get();
            foreach ($ingredients as $ingredient) {
                $deduct = $needed[$ingredient->id];
                $balance = round((float) $ingredient->current_stock - $deduct, 4);
                $notes = "Order {$order->order_number} confirmed";
                if (! config('restaurant.pos.allow_negative_stock', false) && $balance < 0) {
                    $balance = 0.0;
                    $notes .= ' (stock depleted to 0)';
                }
                $ingredient->forceFill(['current_stock' => $balance])->save();
                InventoryTransaction::query()->create([
                    'ingredient_id' => $ingredient->id,
                    'order_id' => $order->id,
                    'user_id' => $actorId,
                    'type' => 'sale_deduction',
                    'quantity_change' => -$deduct,
                    'balance_after' => $balance,
                    'notes' => $notes,
                ]);
            }
        });
    }

    public function restockForOrder(Order $order, ?int $actorId = null): void
    {
        DB::transaction(function () use ($order, $actorId): void {
            Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (InventoryTransaction::query()->where('order_id', $order->id)->where('type', 'void_restock')->exists()) {
                return;
            }
            $deductions = InventoryTransaction::query()
                ->where('order_id', $order->id)->where('type', 'sale_deduction')->orderBy('ingredient_id')->get();
            if ($deductions->isEmpty()) {
                return;
            }
            $ingredients = Ingredient::query()
                ->whereIn('id', $deductions->pluck('ingredient_id')->unique()->all())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($deductions as $deduction) {
                $ingredient = $ingredients->get($deduction->ingredient_id);
                if ($ingredient === null) {
                    continue;
                }
                $quantity = abs((float) $deduction->quantity_change);
                $balance = round((float) $ingredient->current_stock + $quantity, 4);
                $ingredient->forceFill(['current_stock' => $balance])->save();
                InventoryTransaction::query()->create([
                    'ingredient_id' => $ingredient->id,
                    'order_id' => $order->id,
                    'user_id' => $actorId,
                    'type' => 'void_restock',
                    'quantity_change' => $quantity,
                    'balance_after' => $balance,
                    'notes' => "Restocked from cancelled/voided {$order->order_number}",
                ]);
            }
        });
    }

    public function recordStockMovement(Ingredient $ingredient, string $type, float $quantityDelta, ?int $actorId = null, ?string $notes = null): InventoryTransaction
    {
        if (! in_array($type, ['purchase_in', 'wastage', 'manual_adjustment'], true)) {
            throw ValidationException::withMessages(['type' => 'Select a valid stock movement.']);
        }
        if ($quantityDelta == 0.0) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must not be zero.']);
        }
        $change = match ($type) {
            'purchase_in' => abs($quantityDelta),
            'wastage' => -abs($quantityDelta),
            default => $quantityDelta,
        };

        return DB::transaction(function () use ($ingredient, $type, $change, $actorId, $notes): InventoryTransaction {
            $locked = Ingredient::query()->whereKey($ingredient->id)->lockForUpdate()->firstOrFail();
            $balance = round((float) $locked->current_stock + $change, 4);
            if ($balance < 0) {
                throw ValidationException::withMessages(['quantity' => 'Stock cannot be reduced below zero.']);
            }
            $locked->forceFill(['current_stock' => $balance])->save();
            $transaction = InventoryTransaction::query()->create([
                'ingredient_id' => $locked->id, 'user_id' => $actorId, 'type' => $type,
                'quantity_change' => $change, 'balance_after' => $balance, 'notes' => $notes,
            ]);
            AuditLog::record('inventory.stock_movement', $locked, null, [
                'type' => $type, 'quantity_change' => $change, 'balance_after' => $balance,
            ], $actorId);

            return $transaction;
        });
    }

    public function getLowStockCount(): int
    {
        return Ingredient::query()->where('is_active', true)->whereColumn('current_stock', '<=', 'reorder_level')->count();
    }
}
