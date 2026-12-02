<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PosShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosShiftService
{
    public function getActiveShift(): ?PosShift
    {
        return PosShift::query()
            ->open()
            ->latest('opened_at')
            ->first();
    }

    public function openShift(User $staff, float $openingCash): PosShift
    {
        if ($openingCash < 0) {
            throw ValidationException::withMessages([
                'opening_cash' => 'Opening cash float cannot be negative.',
            ]);
        }

        return DB::transaction(function () use ($staff, $openingCash): PosShift {
            if ($this->getActiveShift() !== null) {
                throw ValidationException::withMessages([
                    'opening_cash' => 'An active POS shift is already open.',
                ]);
            }

            $shift = PosShift::query()->create([
                'opened_by' => $staff->id,
                'opened_at' => now(),
                'opening_cash' => round($openingCash, 2),
                'status' => 'open',
            ]);

            AuditLog::record(
                'pos_shift.opened',
                $shift,
                null,
                ['opening_cash' => (string) $shift->opening_cash],
                $staff->id,
            );

            return $shift;
        });
    }

    /**
     * @return array{
     *     opening_cash: float,
     *     cash_net: float,
     *     qr_duitnow_total: float,
     *     card_total: float,
     *     e_wallet_total: float,
     *     cash_refunded: float,
     *     non_cash_refunded: float,
     *     expected_cash: float,
     *     gross_sales: float,
     *     orders_count: int,
     *     voided_orders_count: int,
     *     refunded_orders_count: int
     * }
     */
    public function summarizeShift(PosShift $shift): array
    {
        $payments = Payment::query()
            ->where('pos_shift_id', $shift->id)
            ->get();

        $captured = $payments->where('status', 'captured');
        $refunded = $payments->where('status', 'refunded');

        $cashNet = round($captured
            ->where('payment_method', PaymentMethod::CASH)
            ->sum(static fn (Payment $payment): float => (float) $payment->amount_tendered - (float) $payment->change_given), 2);

        $qrTotal = round($captured
            ->where('payment_method', PaymentMethod::QR_DUITNOW)
            ->sum(static fn (Payment $payment): float => (float) $payment->amount_due), 2);

        $cardTotal = round($captured
            ->where('payment_method', PaymentMethod::CARD)
            ->sum(static fn (Payment $payment): float => (float) $payment->amount_due), 2);

        $eWalletTotal = round($captured
            ->where('payment_method', PaymentMethod::E_WALLET)
            ->sum(static fn (Payment $payment): float => (float) $payment->amount_due), 2);

        $cashRefunded = round($refunded
            ->where('payment_method', PaymentMethod::CASH)
            ->sum(static fn (Payment $payment): float => (float) $payment->amount_due), 2);

        $nonCashRefunded = round($refunded
            ->filter(static fn (Payment $payment): bool => $payment->payment_method !== PaymentMethod::CASH)
            ->sum(static fn (Payment $payment): float => (float) $payment->amount_due), 2);

        $expectedCash = round((float) $shift->opening_cash + $cashNet - $cashRefunded, 2);
        $grossSales = round($cashNet + $qrTotal + $cardTotal + $eWalletTotal, 2);

        $ordersCount = Order::query()
            ->where('pos_shift_id', $shift->id)
            ->where('payment_status', PaymentStatus::PAID->value)
            ->count();

        $voidedOrdersCount = Order::query()
            ->where('pos_shift_id', $shift->id)
            ->where('payment_status', PaymentStatus::VOIDED->value)
            ->count();

        $refundedOrdersCount = Order::query()
            ->where('pos_shift_id', $shift->id)
            ->where('payment_status', PaymentStatus::REFUNDED->value)
            ->count();

        return [
            'opening_cash' => round((float) $shift->opening_cash, 2),
            'cash_net' => $cashNet,
            'qr_duitnow_total' => $qrTotal,
            'card_total' => $cardTotal,
            'e_wallet_total' => $eWalletTotal,
            'cash_refunded' => $cashRefunded,
            'non_cash_refunded' => $nonCashRefunded,
            'expected_cash' => $expectedCash,
            'gross_sales' => $grossSales,
            'orders_count' => $ordersCount,
            'voided_orders_count' => $voidedOrdersCount,
            'refunded_orders_count' => $refundedOrdersCount,
        ];
    }

    public function closeShift(PosShift $shift, User $staff, float $actualCash, ?string $closingNotes = null): PosShift
    {
        if ($actualCash < 0) {
            throw ValidationException::withMessages([
                'actual_cash' => 'Actual drawer cash cannot be negative.',
            ]);
        }

        return DB::transaction(function () use ($shift, $staff, $actualCash, $closingNotes): PosShift {
            $lockedShift = PosShift::query()
                ->whereKey($shift->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedShift->status !== 'open' || $lockedShift->closed_at !== null) {
                throw ValidationException::withMessages([
                    'shift' => 'This POS shift is already closed.',
                ]);
            }

            $summary = $this->summarizeShift($lockedShift);
            $expectedCash = $summary['expected_cash'];
            $actualCashRounded = round($actualCash, 2);
            $variance = round($actualCashRounded - $expectedCash, 2);

            $lockedShift->forceFill([
                'closed_by' => $staff->id,
                'closed_at' => now(),
                'expected_cash' => $expectedCash,
                'actual_cash' => $actualCashRounded,
                'cash_variance' => $variance,
                'status' => 'closed',
                'closing_notes' => filled($closingNotes) ? trim($closingNotes) : null,
            ])->save();

            AuditLog::record(
                'pos_shift.closed',
                $lockedShift,
                null,
                [
                    'expected_cash' => (string) $lockedShift->expected_cash,
                    'actual_cash' => (string) $lockedShift->actual_cash,
                    'cash_variance' => (string) $lockedShift->cash_variance,
                ],
                $staff->id,
            );

            return $lockedShift->fresh(['opener', 'closer']);
        });
    }
}
