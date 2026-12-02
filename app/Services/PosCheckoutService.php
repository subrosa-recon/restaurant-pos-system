<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\RestaurantSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PosCheckoutService
{
    public function __construct(
        private readonly OrderPricingService $pricingService,
        private readonly OrderSubmissionService $submissionService,
        private readonly PosShiftService $shiftService,
        private readonly PinOverrideService $pinOverrideService,
        private readonly InventoryService $inventoryService,
    ) {}

    /**
     * @param  array<int, array{menu_item_id: int, quantity: int, modifier_ids?: array<int, int>, notes?: ?string}>  $cartLines
     */
    public function createWalkInOrder(
        array $cartLines,
        User $cashier,
        OrderType $orderType = OrderType::TAKEAWAY,
        ?DiningTable $diningTable = null,
        ?string $customerName = null,
        ?string $customerPhone = null,
        ?string $promoCodeString = null,
        ?string $specialInstructions = null,
        bool $settleNow = false,
        array $tenders = [],
    ): Order {
        if ($settleNow && $tenders === []) {
            throw ValidationException::withMessages([
                'tenders' => 'Add a payment tender to settle this order.',
            ]);
        }

        if ($orderType === OrderType::DINE_IN && $diningTable === null) {
            throw ValidationException::withMessages([
                'dining_table_id' => 'Select a table for dine-in orders.',
            ]);
        }

        $shift = $this->shiftService->getActiveShift();
        $order = $this->submissionService->createOrder(
            orderType: $orderType,
            cartLines: $cartLines,
            diningTable: $diningTable,
            promoCodeString: $promoCodeString,
            customerName: $customerName,
            customerPhone: $customerPhone,
            specialInstructions: $specialInstructions,
            createdBy: $cashier,
            posShiftId: $shift?->id,
            initialStatus: OrderStatus::CONFIRMED,
            auditAction: 'order.created_pos',
        );

        $this->inventoryService->deductForOrder($order, $cashier->id);

        if (! $settleNow) {
            return $order;
        }

        if ($tenders === []) {
            throw ValidationException::withMessages([
                'tenders' => 'Add a payment tender to settle this order.',
            ]);
        }

        return $this->settleOrder($order, $tenders, $cashier, $promoCodeString, requireFullPayment: true);
    }

    /**
     * @param  array<int, array{method: PaymentMethod|string, amount: float|int|string, tendered?: float|int|string, external_txn_ref?: ?string}>  $tenders
     */
    public function settleOrder(
        Order $order,
        array $tenders,
        User $cashier,
        ?string $promoCodeString = null,
        bool $requireFullPayment = false,
    ): Order {
        if ($tenders === []) {
            throw ValidationException::withMessages(['tenders' => 'Add at least one payment tender.']);
        }

        return DB::transaction(function () use ($order, $tenders, $cashier, $promoCodeString, $requireFullPayment): Order {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->payment_status === PaymentStatus::PAID || $lockedOrder->status === OrderStatus::CANCELLED) {
                throw ValidationException::withMessages(['order' => 'This order can no longer accept payment.']);
            }

            $normalizedTenders = [];

            foreach ($tenders as $index => $tender) {
                try {
                    $method = $tender['method'] instanceof PaymentMethod
                        ? $tender['method']
                        : PaymentMethod::from((string) $tender['method']);
                } catch (\ValueError) {
                    throw ValidationException::withMessages(["tenders.{$index}.method" => 'Select a valid payment method.']);
                }

                $amount = round((float) ($tender['amount'] ?? 0), 2);
                $tendered = round((float) ($tender['tendered'] ?? $amount), 2);

                if ($amount <= 0) {
                    throw ValidationException::withMessages(["tenders.{$index}.amount" => 'Tender amount must be greater than zero.']);
                }

                if ($method === PaymentMethod::CASH && $tendered < $amount) {
                    throw ValidationException::withMessages(['tendered' => 'Cash tendered cannot be less than amount due.']);
                }

                if ($method !== PaymentMethod::CASH && abs($tendered - $amount) > 0.001) {
                    throw ValidationException::withMessages(["tenders.{$index}.tendered" => 'Non-cash tendered must equal the amount applied.']);
                }

                $normalizedTenders[] = [
                    ...$tender,
                    'method' => $method,
                    'amount' => $amount,
                    'tendered' => $tendered,
                ];
            }

            $hasCashTender = collect($normalizedTenders)->contains(
                static fn (array $tender): bool => $tender['method'] === PaymentMethod::CASH
            );

            $activeShift = $this->shiftService->getActiveShift();
            if ($hasCashTender && config('restaurant.pos.require_shift_open_for_cash', true) && $activeShift === null) {
                throw ValidationException::withMessages([
                    'shift' => 'Please open a Cash Drawer Shift before accepting cash payments.',
                ]);
            }

            $lines = $lockedOrder->items()->with('modifiers')->get()->map(static fn ($item): array => [
                'unit_price' => (float) $item->unit_price_snapshot,
                'modifiers_total' => (float) $item->modifiers_total,
                'quantity' => (int) $item->quantity,
            ])->all();

            $promoCode = null;
            $normalizedCode = filled($promoCodeString) ? strtoupper(trim($promoCodeString)) : null;
            $existingPromoId = $lockedOrder->promo_code_id;

            if ($normalizedCode !== null) {
                $promoCode = PromoCode::query()->where('code', $normalizedCode)->lockForUpdate()->first();
                if ($promoCode === null || ! $this->promoCanApply(
                    $promoCode,
                    (float) $lockedOrder->subtotal,
                    $promoCode->id === $existingPromoId,
                )) {
                    throw ValidationException::withMessages(['promo_code' => 'The promo code is invalid or no longer available.']);
                }
            } elseif ($lockedOrder->promoCode !== null) {
                $promoCode = PromoCode::query()->whereKey($lockedOrder->promo_code_id)->lockForUpdate()->first();
                if ($promoCode !== null && ! $this->promoCanApply($promoCode, (float) $lockedOrder->subtotal, true)) {
                    throw ValidationException::withMessages(['promo_code' => 'The applied promo code is no longer available.']);
                }
            }

            $cashRoundingEnabled = (bool) RestaurantSetting::getValue('cash_rounding_enabled', true);
            $previousCashTender = $lockedOrder->payments()
                ->where('status', 'captured')
                ->where('payment_method', PaymentMethod::CASH->value)
                ->exists();
            $pricing = $this->pricingService->calculate(
                $lines,
                $lockedOrder->order_type,
                $promoCode === null ? null : $this->promoForPricing($promoCode, $promoCode->id === $existingPromoId),
                ($hasCashTender || $previousCashTender) && $cashRoundingEnabled,
            );

            $lockedOrder->forceFill([
                'promo_code_id' => $promoCode?->id,
                'subtotal' => $pricing['subtotal'],
                'discount_amount' => $pricing['discount_amount'],
                'service_charge_amount' => $pricing['service_charge_amount'],
                'sst_amount' => $pricing['sst_amount'],
                'rounding_adjustment' => $pricing['rounding_adjustment'],
                'grand_total' => $pricing['grand_total'],
            ])->save();

            $alreadyPaid = round((float) $lockedOrder->payments()->where('status', 'captured')->sum('amount_due'), 2);
            $remainingDue = max(0.00, round((float) $lockedOrder->grand_total - $alreadyPaid, 2));
            $allocated = round(collect($normalizedTenders)->sum(static fn (array $t): float => (float) $t['amount']), 2);

            if ($allocated > round($remainingDue + 0.001, 2)) {
                throw ValidationException::withMessages(['tenders' => 'Tender allocations cannot exceed the remaining balance.']);
            }

            if ($requireFullPayment && $allocated < $remainingDue) {
                throw ValidationException::withMessages(['tenders' => 'The full balance is required. Check the balance before retrying.']);
            }

            foreach ($normalizedTenders as $tender) {
                /** @var PaymentMethod $method */
                $method = $tender['method'];
                $amountDue = round((float) $tender['amount'], 2);
                $amountTendered = $method === PaymentMethod::CASH
                    ? round((float) $tender['tendered'], 2)
                    : $amountDue;

                Payment::query()->create([
                    'order_id' => $lockedOrder->id,
                    'pos_shift_id' => $activeShift?->id,
                    'received_by' => $cashier->id,
                    'payment_reference' => 'PAY-'.now()->format('YmdHis').'-'.strtoupper(Str::random(5)),
                    'payment_method' => $method,
                    'amount_due' => $amountDue,
                    'amount_tendered' => $amountTendered,
                    'change_given' => $method === PaymentMethod::CASH ? round($amountTendered - $amountDue, 2) : 0.00,
                    'external_txn_ref' => $method === PaymentMethod::CASH ? null : ($tender['external_txn_ref'] ?? null),
                    'status' => 'captured',
                    'paid_at' => now(),
                ]);
            }

            $newTotalPaid = round($alreadyPaid + $allocated, 2);
            $grandTotal = (float) $lockedOrder->grand_total;

            if ($newTotalPaid >= $grandTotal) {
                $capturedTotal = round((float) $lockedOrder->payments()->where('status', 'captured')->sum('amount_due'), 2);
                if (abs($capturedTotal - $grandTotal) > 0.001) {
                    throw ValidationException::withMessages(['tenders' => 'Captured payment total must equal the order grand total.']);
                }

                $lockedOrder->payment_status = PaymentStatus::PAID;
                if ($lockedOrder->status === OrderStatus::PENDING_CONFIRMATION) {
                    $lockedOrder->status = OrderStatus::CONFIRMED;
                    $lockedOrder->confirmed_at = now();
                    $this->inventoryService->deductForOrder($lockedOrder, $cashier->id);
                }
                if ($lockedOrder->order_type !== OrderType::DINE_IN && $lockedOrder->status === OrderStatus::READY) {
                    $lockedOrder->status = OrderStatus::COMPLETED;
                    $lockedOrder->completed_at = now();
                }

                if ($lockedOrder->dining_table_id !== null) {
                    $this->releaseTableIfSettled($lockedOrder);
                }
            } else {
                $lockedOrder->payment_status = PaymentStatus::PARTIALLY_PAID;
            }

            if ($promoCode !== null && $promoCode->id !== $existingPromoId) {
                $promoCode->increment('times_used');
            }

            $lockedOrder->pos_shift_id ??= $activeShift?->id;
            $lockedOrder->save();

            AuditLog::record(
                'order.settled_pos',
                $lockedOrder,
                null,
                [
                    'payment_status' => $lockedOrder->payment_status->value,
                    'grand_total' => (string) $lockedOrder->grand_total,
                    'captured_total' => (string) $newTotalPaid,
                ],
                $cashier->id,
            );

            return $lockedOrder->fresh(['items.modifiers', 'payments.receiver', 'diningTable', 'promoCode']);
        });
    }

    public function voidOrRefundOrder(
        Order $order,
        User $operator,
        string $reason,
        ?string $managerPin = null,
    ): Order {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required to void or refund an order.']);
        }

        $authorizer = $operator->isManagement()
            ? $operator
            : (filled($managerPin)
                ? $this->pinOverrideService->verifyManagerPin($managerPin, "void_or_refund:{$order->order_number}", $operator)
                : null);

        if ($authorizer === null) {
            throw ValidationException::withMessages([
                'managerPin' => 'A valid manager 6-digit PIN is required. After too many attempts, wait five minutes.',
            ]);
        }

        return DB::transaction(function () use ($order, $operator, $reason, $authorizer): Order {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($lockedOrder->payment_status === PaymentStatus::VOIDED || $lockedOrder->payment_status === PaymentStatus::REFUNDED) {
                throw ValidationException::withMessages(['order' => 'This order has already been voided or refunded.']);
            }

            if ($lockedOrder->payment_status === PaymentStatus::UNPAID) {
                $lockedOrder->payment_status = PaymentStatus::VOIDED;
            } else {
                $lockedOrder->payments()->where('status', 'captured')->update(['status' => 'refunded']);
                $lockedOrder->payment_status = PaymentStatus::REFUNDED;
            }

            $lockedOrder->status = OrderStatus::CANCELLED;
            $lockedOrder->cancelled_at = now();
            $lockedOrder->cancellation_reason = $reason;
            $lockedOrder->save();
            $this->inventoryService->restockForOrder($lockedOrder, $operator->id);

            if ($lockedOrder->dining_table_id !== null) {
                $this->releaseTableIfSettled($lockedOrder);
            }

            AuditLog::record(
                'order.voided_or_refunded',
                $lockedOrder,
                null,
                [
                    'reason' => $reason,
                    'authorized_by' => $authorizer->username,
                    'new_payment_status' => $lockedOrder->payment_status->value,
                ],
                $operator->id,
            );

            return $lockedOrder->fresh(['payments', 'diningTable']);
        });
    }

    private function releaseTableIfSettled(Order $order): void
    {
        $hasOutstanding = Order::query()
            ->where('dining_table_id', $order->dining_table_id)
            ->where('id', '!=', $order->id)
            ->where('status', '!=', OrderStatus::CANCELLED->value)
            ->whereIn('payment_status', [PaymentStatus::UNPAID->value, PaymentStatus::PARTIALLY_PAID->value])
            ->exists();

        if (! $hasOutstanding) {
            DiningTable::query()->whereKey($order->dining_table_id)->update(['status' => 'available']);
        }
    }

    private function promoCanApply(PromoCode $promo, float $subtotal, bool $alreadyApplied): bool
    {
        $now = now();

        return $promo->is_active
            && ($promo->starts_at === null || $promo->starts_at->lte($now))
            && ($promo->expires_at === null || $promo->expires_at->gte($now))
            && ($promo->usage_limit === null || $promo->times_used < $promo->usage_limit || $alreadyApplied)
            && $subtotal >= (float) $promo->min_order_amount;
    }

    private function promoForPricing(PromoCode $promo, bool $alreadyApplied): PromoCode
    {
        $promoForPricing = clone $promo;

        if ($alreadyApplied && $promoForPricing->usage_limit !== null) {
            $promoForPricing->times_used = min(
                $promoForPricing->times_used,
                max(0, $promoForPricing->usage_limit - 1),
            );
        }

        return $promoForPricing;
    }
}
