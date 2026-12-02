<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $order->order_number }}</title>
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { width: 80mm; margin: 0; color: #000; background: #fff; font: 11px/1.35 ui-monospace, SFMono-Regular, Consolas, monospace; }
        .receipt { width: 80mm; padding: 3mm; }
        .center { text-align: center; }
        .brand { font: 800 18px/1.2 system-ui, sans-serif; }
        .muted { color: #333; }
        .rule { border-top: 1px dashed #111; margin: 2mm 0; }
        .row { display: flex; justify-content: space-between; gap: 2mm; }
        .row span:last-child { text-align: right; white-space: nowrap; }
        .item { margin: 2mm 0; }
        .total { font-size: 14px; font-weight: 900; }
        .print { min-height: 44px; border: 0; border-radius: 8px; padding: 8px 16px; background: #0b625a; color: #fff; font: 650 14px system-ui; cursor: pointer; }
        .print:hover { background: #084c46; }
        .print:focus-visible { outline: 2px solid #0b625a; outline-offset: 3px; }
        @media screen {
            body { width: auto; padding: 1rem; background: #f5f7f6; }
            .print { display: block; margin: 0 auto 1rem; }
            .receipt { width: min(100%, 80mm); margin: 0 auto; border: 1px solid #dce4e2; border-radius: 10px; background: #fff; }
            .row > :first-child { min-width: 0; overflow-wrap: anywhere; }
        }
        @media print { .print { display: none; } }
    </style>
</head>
<body>
<button class="print" onclick="window.print()">Print receipt</button>
<main class="receipt" id="thermal-receipt-root">
    <header class="center">
        <div class="brand">{{ $restaurantName }}</div>
        @if ($restaurantAddress)<div>{{ $restaurantAddress }}</div>@endif
        @if ($restaurantPhone)<div>{{ $restaurantPhone }}</div>@endif
        <div class="rule"></div>
        <strong>TAX INVOICE / RECEIPT</strong>
    </header>
    <div class="rule"></div>
    <div class="row"><span>Order</span><strong>{{ $order->order_number }}</strong></div>
    <div class="row"><span>Date</span><span>{{ $order->created_at?->format('d/m/Y H:i') }}</span></div>
    <div class="row"><span>Type</span><span>{{ $order->order_type->label() }}</span></div>
    @if ($order->diningTable)<div class="row"><span>Table</span><span>{{ $order->diningTable->table_number }} — {{ $order->diningTable->zone }}</span></div>@endif
    @if ($order->customer_name)<div class="row"><span>Customer</span><span>{{ $order->customer_name }}</span></div>@endif
    <div class="rule"></div>
    @foreach ($order->items as $item)
        <section class="item">
            <div class="row"><strong>{{ $item->quantity }} × {{ $item->item_name_snapshot }}</strong><span>RM {{ number_format((float) $item->line_total, 2) }}</span></div>
            @foreach ($item->modifiers as $modifier)
                <div class="row muted"><span>  + {{ $modifier->modifier_name_snapshot }}</span><span>RM {{ number_format((float) $modifier->price_delta_snapshot, 2) }}</span></div>
            @endforeach
            @if ($item->notes)<div class="muted">Note: {{ $item->notes }}</div>@endif
        </section>
    @endforeach
    @if ($order->special_instructions)<div class="muted">Order note: {{ $order->special_instructions }}</div>@endif
    <div class="rule"></div>
    <div class="row"><span>Subtotal</span><span>RM {{ number_format((float) $order->subtotal, 2) }}</span></div>
    @if ((float) $order->discount_amount > 0)
        <div class="row"><span>Discount{{ $order->promoCode ? ' ('.$order->promoCode->code.')' : '' }}</span><span>- RM {{ number_format((float) $order->discount_amount, 2) }}</span></div>
    @endif
    @if ((float) $order->service_charge_amount > 0)<div class="row"><span>Service charge</span><span>RM {{ number_format((float) $order->service_charge_amount, 2) }}</span></div>@endif
    @if ((float) $order->sst_amount > 0)<div class="row"><span>SST</span><span>RM {{ number_format((float) $order->sst_amount, 2) }}</span></div>@endif
    @if ((float) $order->rounding_adjustment !== 0.0)<div class="row"><span>Cash rounding</span><span>{{ (float) $order->rounding_adjustment > 0 ? '+' : '-' }} RM {{ number_format(abs((float) $order->rounding_adjustment), 2) }}</span></div>@endif
    <div class="rule"></div>
    <div class="row total"><span>TOTAL</span><span>RM {{ number_format((float) $order->grand_total, 2) }}</span></div>
    <div class="row"><span>Payment status</span><span>{{ $order->payment_status->label() }}</span></div>
    @foreach ($order->payments as $payment)
        <div class="row"><span>{{ $payment->payment_method->label() }}</span><span>RM {{ number_format((float) $payment->amount_due, 2) }}</span></div>
        @if ((float) $payment->change_given > 0)<div class="row"><span>Change</span><span>RM {{ number_format((float) $payment->change_given, 2) }}</span></div>@endif
        @if ($payment->external_txn_ref)<div class="muted">Ref: {{ $payment->external_txn_ref }}</div>@endif
    @endforeach
    <div class="rule"></div>
    <footer class="center">{{ $receiptFooter }}</footer>
</main>
<script>window.addEventListener('load', () => window.print(), { once: true });</script>
</body>
</html>
