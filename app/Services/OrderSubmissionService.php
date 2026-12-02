<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Modifier;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderSubmissionService
{
    public function __construct(
        private readonly OrderPricingService $pricingService,
    ) {}

    /**
     * Create a transactional order with item/modifier snapshots and pricing.
     *
     * @param  array<int, array{menu_item_id: int, quantity: int, modifier_ids?: array<int, int>, notes?: ?string}>  $cartLines
     */
    public function createOrder(
        OrderType $orderType,
        array $cartLines,
        ?DiningTable $diningTable = null,
        ?string $promoCodeString = null,
        ?string $customerName = null,
        ?string $customerPhone = null,
        ?string $specialInstructions = null,
        ?string $guestSessionToken = null,
        ?User $createdBy = null,
        ?int $posShiftId = null,
        OrderStatus $initialStatus = OrderStatus::PENDING_CONFIRMATION,
        string $auditAction = 'order.created',
    ): Order {
        if (count($cartLines) === 0) {
            throw ValidationException::withMessages([
                'cart' => 'Add at least one menu item before placing an order.',
            ]);
        }

        if ($orderType === OrderType::DINE_IN && $diningTable === null) {
            throw ValidationException::withMessages([
                'dining_table_id' => 'Select a dining table for a dine-in order.',
            ]);
        }

        return DB::transaction(function () use (
            $orderType,
            $cartLines,
            $diningTable,
            $promoCodeString,
            $customerName,
            $customerPhone,
            $specialInstructions,
            $guestSessionToken,
            $createdBy,
            $posShiftId,
            $initialStatus,
            $auditAction,
        ): Order {
            $preparedLines = [];
            $pricingLines = [];

            foreach ($cartLines as $index => $line) {
                $quantity = (int) ($line['quantity'] ?? 0);

                if ($quantity < 1) {
                    throw ValidationException::withMessages([
                        "cart.{$index}" => 'Item quantity must be at least 1.',
                    ]);
                }

                $menuItem = MenuItem::query()
                    ->with(['modifiers', 'category'])
                    ->find($line['menu_item_id'] ?? null);

                if ($menuItem === null || ! $menuItem->is_available || ! ($menuItem->category?->is_active ?? false)) {
                    throw ValidationException::withMessages([
                        "cart.{$index}" => 'One of the selected dishes is no longer available.',
                    ]);
                }

                $requestedModifierIds = collect($line['modifier_ids'] ?? [])
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->unique()
                    ->values();

                $attachedModifiers = $menuItem->modifiers->keyBy('id');

                foreach ($requestedModifierIds as $modifierId) {
                    $modifier = $attachedModifiers->get($modifierId);

                    if (! $modifier instanceof Modifier || ! $modifier->is_active) {
                        throw ValidationException::withMessages([
                            "cart.{$index}" => "An invalid or inactive modifier was selected for {$menuItem->name}.",
                        ]);
                    }
                }

                $selectedModifiers = $requestedModifierIds
                    ->map(static fn (int $id): Modifier => $attachedModifiers->get($id))
                    ->values();

                $byGroup = $selectedModifiers->groupBy('group_name');

                foreach ($menuItem->modifiers->groupBy('group_name') as $groupName => $groupModifiers) {
                    $selectedInGroup = $byGroup->get($groupName, collect());
                    $isRequired = $groupModifiers->contains(static fn (Modifier $m): bool => (bool) $m->pivot->is_required);
                    $maxSelections = $groupModifiers->max(static fn (Modifier $m): int => (int) ($m->pivot->max_selections ?? 1));

                    if ($isRequired && $selectedInGroup->isEmpty()) {
                        throw ValidationException::withMessages([
                            "cart.{$index}" => "{$menuItem->name} requires a selection for {$groupName}.",
                        ]);
                    }

                    if ($maxSelections > 0 && $selectedInGroup->count() > $maxSelections) {
                        throw ValidationException::withMessages([
                            "cart.{$index}" => "{$menuItem->name} allows at most {$maxSelections} selection(s) in {$groupName}.",
                        ]);
                    }
                }

                $unitPrice = round((float) $menuItem->price, 2);
                $modifiersTotal = round($selectedModifiers->sum(static fn (Modifier $m): float => (float) $m->price_delta), 2);
                $lineTotal = round(($unitPrice + $modifiersTotal) * $quantity, 2);

                $preparedLines[] = [
                    'menu_item' => $menuItem,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'modifiers_total' => $modifiersTotal,
                    'line_total' => $lineTotal,
                    'modifiers' => $selectedModifiers,
                    'notes' => filled($line['notes'] ?? null) ? trim((string) $line['notes']) : null,
                ];

                $pricingLines[] = [
                    'unit_price' => $unitPrice,
                    'modifiers_total' => $modifiersTotal,
                    'quantity' => $quantity,
                ];
            }

            $promoCode = null;
            $normalizedCode = filled($promoCodeString) ? strtoupper(trim((string) $promoCodeString)) : null;

            if ($normalizedCode !== null) {
                $promoCode = PromoCode::query()
                    ->where('code', $normalizedCode)
                    ->lockForUpdate()
                    ->first();

                $preliminarySubtotal = round(collect($pricingLines)->sum(
                    static fn (array $l): float => ($l['unit_price'] + $l['modifiers_total']) * $l['quantity']
                ), 2);

                if ($promoCode === null || ! $promoCode->isValidForSubtotal($preliminarySubtotal)) {
                    throw ValidationException::withMessages([
                        'promo_code' => 'The promo code is invalid, expired, or does not meet the minimum order amount.',
                    ]);
                }
            }

            $pricing = $this->pricingService->calculate($pricingLines, $orderType, $promoCode, false);

            $order = Order::query()->create([
                'order_number' => Order::generateOrderNumber(),
                'order_type' => $orderType,
                'status' => $initialStatus,
                'payment_status' => PaymentStatus::UNPAID,
                'dining_table_id' => $diningTable?->id,
                'pos_shift_id' => $posShiftId,
                'promo_code_id' => $promoCode?->id,
                'created_by' => $createdBy?->id,
                'customer_name' => filled($customerName) ? trim($customerName) : null,
                'customer_phone' => filled($customerPhone) ? trim($customerPhone) : null,
                'guest_session_token' => $guestSessionToken ?? ($createdBy === null ? Str::random(40) : null),
                'subtotal' => $pricing['subtotal'],
                'discount_amount' => $pricing['discount_amount'],
                'service_charge_amount' => $pricing['service_charge_amount'],
                'sst_amount' => $pricing['sst_amount'],
                'rounding_adjustment' => $pricing['rounding_adjustment'],
                'grand_total' => $pricing['grand_total'],
                'special_instructions' => filled($specialInstructions) ? trim($specialInstructions) : null,
                'confirmed_at' => $initialStatus === OrderStatus::CONFIRMED ? now() : null,
            ]);

            foreach ($preparedLines as $line) {
                /** @var MenuItem $menuItem */
                $menuItem = $line['menu_item'];

                $orderItem = OrderItem::query()->create([
                    'order_id' => $order->id,
                    'menu_item_id' => $menuItem->id,
                    'item_name_snapshot' => $menuItem->name,
                    'unit_price_snapshot' => $line['unit_price'],
                    'quantity' => $line['quantity'],
                    'modifiers_total' => $line['modifiers_total'],
                    'line_total' => $line['line_total'],
                    'kitchen_status' => $initialStatus === OrderStatus::CONFIRMED ? 'queued' : 'pending',
                    'notes' => $line['notes'],
                ]);

                foreach ($line['modifiers'] as $modifier) {
                    /** @var Modifier $modifier */
                    OrderItemModifier::query()->create([
                        'order_item_id' => $orderItem->id,
                        'modifier_id' => $modifier->id,
                        'modifier_name_snapshot' => $modifier->name,
                        'price_delta_snapshot' => round((float) $modifier->price_delta, 2),
                    ]);
                }
            }

            if ($promoCode !== null) {
                $promoCode->increment('times_used');
            }

            if ($diningTable !== null && $orderType === OrderType::DINE_IN) {
                $diningTable->forceFill(['status' => 'occupied'])->save();
            }

            AuditLog::record(
                $auditAction,
                $order,
                null,
                [
                    'order_number' => $order->order_number,
                    'order_type' => $order->order_type->value,
                    'grand_total' => (string) $order->grand_total,
                    'items_count' => count($preparedLines),
                ],
                $createdBy?->id,
            );

            return $order->fresh(['items.modifiers', 'diningTable', 'promoCode']);
        });
    }
}
