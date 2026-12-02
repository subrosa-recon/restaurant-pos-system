<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderType;
use App\Models\PromoCode;
use App\Models\RestaurantSetting;

class OrderPricingService
{
    /**
     * Compute deterministic MYR pricing, promo discount, service charge, SST,
     * optional 5-sen cash rounding, and grand total.
     *
     * @param  array<int, array{unit_price: float|int|string, modifiers_total?: float|int|string, quantity: int}>  $cartLines
     * @return array{
     *     subtotal: float,
     *     discount_amount: float,
     *     service_charge_amount: float,
     *     sst_amount: float,
     *     rounding_adjustment: float,
     *     grand_total: float
     * }
     */
    public function calculate(
        array $cartLines,
        OrderType $orderType,
        ?PromoCode $promoCode = null,
        bool $applyCashRounding = false,
    ): array {
        $subtotal = round(collect($cartLines)->sum(
            static fn (array $line): float => ((float) $line['unit_price'] + (float) ($line['modifiers_total'] ?? 0)) * (int) $line['quantity']
        ), 2);

        $discountAmount = ($promoCode !== null && $promoCode->isValidForSubtotal($subtotal))
            ? $promoCode->calculateDiscount($subtotal)
            : 0.00;

        $taxableBase = max(0.00, round($subtotal - $discountAmount, 2));

        $scEnabled = (bool) RestaurantSetting::getValue(
            'service_charge_enabled',
            config('restaurant.tax.service_charge_enabled', true),
        );
        $scRate = (float) RestaurantSetting::getValue(
            'service_charge_rate',
            config('restaurant.tax.service_charge_rate', 0.10),
        );
        $sstEnabled = (bool) RestaurantSetting::getValue(
            'sst_enabled',
            config('restaurant.tax.sst_enabled', true),
        );
        $sstRate = (float) RestaurantSetting::getValue(
            'sst_rate',
            config('restaurant.tax.sst_rate', 0.06),
        );

        $serviceChargeAmount = ($scEnabled && $orderType === OrderType::DINE_IN)
            ? round($taxableBase * $scRate, 2)
            : 0.00;

        $sstAmount = $sstEnabled
            ? round($taxableBase * $sstRate, 2)
            : 0.00;

        $preRoundingTotal = round($taxableBase + $serviceChargeAmount + $sstAmount, 2);
        $roundingAdjustment = $applyCashRounding ? $this->calculateFiveSenRounding($preRoundingTotal) : 0.00;
        $grandTotal = round($preRoundingTotal + $roundingAdjustment, 2);

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'service_charge_amount' => $serviceChargeAmount,
            'sst_amount' => $sstAmount,
            'rounding_adjustment' => $roundingAdjustment,
            'grand_total' => $grandTotal,
        ];
    }

    /**
     * Bank Negara Malaysia 5-sen rounding:
     * .01 / .02 -> .00 (-0.01 / -0.02)
     * .03 / .04 -> .05 (+0.02 / +0.01)
     * .06 / .07 -> .05 (-0.01 / -0.02)
     * .08 / .09 -> .10 (+0.02 / +0.01)
     */
    public function calculateFiveSenRounding(float $amount): float
    {
        $cents = (int) round($amount * 100);
        $remainder = $cents % 5;

        if ($remainder === 0) {
            return 0.00;
        }

        $deltaCents = $remainder <= 2 ? -$remainder : (5 - $remainder);

        return round($deltaCents / 100, 2);
    }
}
