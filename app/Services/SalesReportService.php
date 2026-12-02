<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\Carbon;

class SalesReportService
{
    public function generateSummary(Carbon $startDate, Carbon $endDate): array
    {
        $orders = Order::query()
            ->where('payment_status', PaymentStatus::PAID->value)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()])
            ->with(['payments', 'items.menuItem'])
            ->orderBy('created_at')->get();
        $count = $orders->count();
        $sum = static fn (string $field): float => round((float) $orders->sum(fn (Order $order): float => (float) $order->{$field}), 2);
        $net = $sum('grand_total');

        $payments = $orders->flatMap->payments->where('status', 'captured')->groupBy(fn ($payment) => $payment->payment_method->value);
        $paymentBreakdown = collect(PaymentMethod::cases())->map(fn (PaymentMethod $method): array => [
            'method' => $method->value,
            'label' => $method->label(),
            'transaction_count' => ($payments->get($method->value) ?? collect())->count(),
            'total_amount' => round((float) ($payments->get($method->value) ?? collect())->sum('amount_due'), 2),
        ])->all();

        $orderTypes = $orders->groupBy(fn (Order $order) => $order->order_type->value);
        $typeBreakdown = collect(OrderType::cases())->map(fn (OrderType $type): array => [
            'type' => $type->value,
            'label' => $type->label(),
            'orders_count' => ($orderTypes->get($type->value) ?? collect())->count(),
            'total_amount' => round((float) ($orderTypes->get($type->value) ?? collect())->sum(fn (Order $order) => (float) $order->grand_total), 2),
        ])->all();

        $daily = $orders->groupBy(fn (Order $order) => $order->created_at->toDateString())
            ->map(fn ($day, $date): array => [
                'date' => $date,
                'orders_count' => $day->count(),
                'sst_collected' => round((float) $day->sum(fn (Order $order) => (float) $order->sst_amount), 2),
                'service_charge_collected' => round((float) $day->sum(fn (Order $order) => (float) $order->service_charge_amount), 2),
                'net_revenue' => round((float) $day->sum(fn (Order $order) => (float) $order->grand_total), 2),
            ])->values()->all();

        $items = $orders->flatMap->items->groupBy(fn (OrderItem $item) => ($item->menu_item_id ?? 'deleted').'|'.$item->item_name_snapshot)
            ->map(function ($rows): array {
                $first = $rows->first();
                $revenue = round((float) $rows->sum(fn (OrderItem $item) => (float) $item->line_total), 2);
                $cogs = round((float) $rows->sum(fn (OrderItem $item) => (float) ($item->menuItem?->cost_price ?? 0) * $item->quantity), 2);

                return [
                    'item_name' => $first->item_name_snapshot,
                    'qty_sold' => (int) $rows->sum('quantity'),
                    'revenue' => $revenue,
                    'estimated_cogs' => $cogs,
                    'gross_profit' => round($revenue - $cogs, 2),
                ];
            })->sortByDesc('qty_sold')->values()->all();

        return [
            'paid_orders_count' => $count,
            'gross_subtotal' => $sum('subtotal'),
            'total_discounts' => $sum('discount_amount'),
            'service_charge_collected' => $sum('service_charge_amount'),
            'sst_collected' => $sum('sst_amount'),
            'cash_rounding_total' => $sum('rounding_adjustment'),
            'net_revenue' => $net,
            'average_order_value' => $count ? round($net / $count, 2) : 0.0,
            'payment_methods' => $paymentBreakdown,
            'order_types' => $typeBreakdown,
            'daily_sales' => $daily,
            'top_items' => $items,
        ];
    }
}
