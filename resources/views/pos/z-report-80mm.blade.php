<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Z-Report · Shift {{ $shift->id }}</title>
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { width: 80mm; margin: 0; color: #000; background: #fff; font: 11px/1.35 ui-monospace, SFMono-Regular, Consolas, monospace; }
        main { width: 80mm; padding: 3mm; }
        .center { text-align: center; }
        .brand { font: 800 18px/1.2 system-ui, sans-serif; }
        .rule { border-top: 1px dashed #111; margin: 2mm 0; }
        .row { display: flex; justify-content: space-between; gap: 2mm; }
        .row span:last-child { text-align: right; white-space: nowrap; }
        .print { min-height: 44px; border: 0; border-radius: 8px; padding: 8px 16px; background: #0b625a; color: #fff; font: 650 14px system-ui; cursor: pointer; }
        .print:hover { background: #084c46; }
        .print:focus-visible { outline: 2px solid #0b625a; outline-offset: 3px; }
        @media screen {
            body { width: auto; padding: 1rem; background: #f5f7f6; }
            .print { display: block; margin: 0 auto 1rem; }
            main { width: min(100%, 80mm); margin: 0 auto; border: 1px solid #dce4e2; border-radius: 10px; background: #fff; }
            .row > :first-child { min-width: 0; overflow-wrap: anywhere; }
        }
        @media print { .print { display: none; } }
    </style>
</head>
<body>
<button class="print" onclick="window.print()">Print Z-Report</button>
<main>
    <header class="center">
        <div class="brand">{{ $restaurantName }}</div>
        <strong>SHIFT Z-REPORT</strong>
        <div>Shift #{{ $shift->id }}</div>
        <div>{{ $generatedAt->format('d/m/Y H:i:s') }}</div>
    </header>
    <div class="rule"></div>
    <div class="row"><span>Opened by</span><span>{{ $shift->opener?->name }}</span></div>
    <div class="row"><span>Opened</span><span>{{ $shift->opened_at?->format('d/m/Y H:i') }}</span></div>
    <div class="row"><span>Closed by</span><span>{{ $shift->closer?->name ?? 'OPEN' }}</span></div>
    <div class="row"><span>Closed</span><span>{{ $shift->closed_at?->format('d/m/Y H:i') ?? 'In progress' }}</span></div>
    <div class="rule"></div>
    <div class="row"><span>Opening cash</span><span>RM {{ number_format($summary['opening_cash'], 2) }}</span></div>
    <div class="row"><span>Cash sales (net)</span><span>RM {{ number_format($summary['cash_net'], 2) }}</span></div>
    <div class="row"><span>QR DuitNow</span><span>RM {{ number_format($summary['qr_duitnow_total'], 2) }}</span></div>
    <div class="row"><span>Card</span><span>RM {{ number_format($summary['card_total'], 2) }}</span></div>
    <div class="row"><span>E-Wallet</span><span>RM {{ number_format($summary['e_wallet_total'], 2) }}</span></div>
    <div class="row"><span>Cash refunds</span><span>- RM {{ number_format($summary['cash_refunded'], 2) }}</span></div>
    <div class="row"><span>Non-cash refunds</span><span>- RM {{ number_format($summary['non_cash_refunded'], 2) }}</span></div>
    <div class="row"><span>Voided orders</span><span>{{ $summary['voided_orders_count'] }}</span></div>
    <div class="row"><span>Refunded orders</span><span>{{ $summary['refunded_orders_count'] }}</span></div>
    <div class="row"><strong>Gross sales</strong><strong>RM {{ number_format($summary['gross_sales'], 2) }}</strong></div>
    <div class="rule"></div>
    <div class="row"><strong>Expected cash</strong><strong>RM {{ number_format($summary['expected_cash'], 2) }}</strong></div>
    @if ($shift->actual_cash !== null)<div class="row"><span>Actual cash</span><span>RM {{ number_format((float) $shift->actual_cash, 2) }}</span></div>@endif
    @if ($shift->cash_variance !== null)<div class="row"><strong>Cash variance</strong><strong>{{ (float) $shift->cash_variance >= 0 ? '+' : '-' }} RM {{ number_format(abs((float) $shift->cash_variance), 2) }}</strong></div>@endif
    <div class="row"><span>Paid orders</span><span>{{ $summary['orders_count'] }}</span></div>
    @if ($shift->closing_notes)<div class="rule"></div><div>Closing notes: {{ $shift->closing_notes }}</div>@endif
    <div class="rule"></div>
    <footer class="center">End of shift report</footer>
</main>
<script>window.addEventListener('load', () => window.print(), { once: true });</script>
</body>
</html>
