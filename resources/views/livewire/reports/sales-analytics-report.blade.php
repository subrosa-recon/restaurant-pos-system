<div class="mx-auto max-w-7xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div><h1 class="workspace-title">Sales & Tax Analytics</h1><p class="workspace-description">Review paid sales, service charges, SST and best-selling items.</p></div>
        <x-workspace.report-tabs current="reports.index" />
    </header>
    <section class="workspace-surface grid gap-3 p-4 min-[360px]:grid-cols-2 sm:items-end md:grid-cols-[1fr_1fr_1fr_auto]" aria-label="Report date range">
        <label class="min-w-0 text-sm font-semibold min-[360px]:col-span-2 md:col-span-1">Period<select wire:model.live="preset" class="workspace-field mt-1 w-full"><option value="today">Today</option><option value="last7">Last 7 Days</option><option value="month">This Month</option><option value="custom">Custom Range</option></select></label>
        <label class="min-w-0 text-sm font-semibold">From<input type="date" wire:model.live="startDate" class="workspace-field mt-1 w-full"></label>
        <label class="min-w-0 text-sm font-semibold">To<input type="date" wire:model.live="endDate" class="workspace-field mt-1 w-full"></label>
        <a href="{{ route('reports.export-csv', ['start_date' => $startDate, 'end_date' => $endDate]) }}" class="workspace-button workspace-button--primary min-h-11 min-[360px]:col-span-2 md:col-span-1">Export CSV</a>
    </section>
    @error('endDate')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
    <section class="workspace-surface" aria-labelledby="sales-summary-title">
        <h2 id="sales-summary-title" class="border-b border-workspace-line px-4 py-3 text-base font-bold">Sales summary</h2>
        <dl class="grid gap-px overflow-hidden rounded-b-xl bg-workspace-line min-[360px]:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            'Gross Revenue (Subtotal)' => $summary['gross_subtotal'],
            'Net Sales' => $summary['net_revenue'],
            'Promo Discounts' => $summary['total_discounts'],
            'Paid Orders' => $summary['paid_orders_count'],
            'Average Ticket' => $summary['average_order_value'],
            'Service Charge' => $summary['service_charge_collected'],
            'SST Collected' => $summary['sst_collected'],
            'Cash Rounding' => $summary['cash_rounding_total'],
        ] as $label => $value)
            <div class="min-w-0 bg-white p-4"><dt class="text-xs font-semibold text-workspace-muted">{{ $label }}</dt><dd class="mt-1 text-xl font-bold tracking-tight wrap-anywhere tabular-nums">{{ in_array($label, ['Paid Orders']) ? number_format($value) : 'RM '.number_format((float)$value, 2) }}</dd></div>
        @endforeach
        </dl>
    </section>
    <section class="grid gap-4 lg:grid-cols-2">
        <article class="workspace-surface p-5"><h2 class="font-bold">Payment methods</h2><div class="mt-4 space-y-3">@forelse ($summary['payment_methods'] as $method)<div><div class="flex justify-between gap-3 text-sm tabular-nums"><span class="font-semibold">{{ $method['label'] }} <span class="text-workspace-muted">({{ $method['transaction_count'] }})</span></span><strong>RM {{ number_format($method['total_amount'],2) }}</strong></div><div class="mt-2 h-1.5 rounded-full bg-workspace" aria-hidden="true"><div class="h-1.5 rounded-full bg-service" style="width:{{ $summary['net_revenue'] > 0 ? min(100, $method['total_amount'] / $summary['net_revenue'] * 100) : 0 }}%"></div></div></div>@empty<p class="text-sm text-workspace-muted">No payments in this date range.</p>@endforelse</div></article>
        <article class="workspace-surface p-5"><h2 class="font-bold">Order types</h2><div class="mt-2 divide-y divide-workspace-line">@forelse ($summary['order_types'] as $type)<div class="flex items-center justify-between gap-3 py-3 text-sm tabular-nums"><span>{{ $type['label'] }} <span class="text-workspace-muted">· {{ $type['orders_count'] }}</span></span><strong>RM {{ number_format($type['total_amount'],2) }}</strong></div>@empty<p class="py-2 text-sm text-workspace-muted">No paid orders in this date range.</p>@endforelse</div></article>
    </section>
    <section class="grid gap-4 xl:grid-cols-2">
        <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white"><header class="border-b p-4"><h2 class="font-black" id="daily-sales-title">Daily sales & tax</h2></header><div class="touch-table overflow-x-auto" tabindex="0" role="region" aria-labelledby="daily-sales-title"><table class="w-full min-w-[560px] text-left text-xs"><thead class="bg-slate-50 text-[10px] uppercase text-slate-500"><tr><th class="p-3">Date</th><th class="p-3">Paid orders</th><th class="p-3">Service charge</th><th class="p-3">SST</th><th class="p-3">Net sales</th></tr></thead><tbody class="divide-y">@forelse ($summary['daily_sales'] as $day)<tr><td class="p-3">{{ $day['date'] }}</td><td class="p-3">{{ $day['orders_count'] }}</td><td class="p-3">RM {{ number_format($day['service_charge_collected'],2) }}</td><td class="p-3">RM {{ number_format($day['sst_collected'],2) }}</td><td class="p-3 font-bold">RM {{ number_format($day['net_revenue'],2) }}</td></tr>@empty<tr><td colspan="5" class="p-8 text-center text-slate-500">No paid sales in this date range.</td></tr>@endforelse</tbody></table></div></article>
        <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white"><header class="border-b p-4"><h2 class="font-black" id="product-mix-title">Top-selling items & gross margin</h2></header><div class="touch-table overflow-x-auto" tabindex="0" role="region" aria-labelledby="product-mix-title"><table class="w-full min-w-[580px] text-left text-xs"><thead class="bg-slate-50 text-[10px] uppercase text-slate-500"><tr><th class="p-3">Menu item</th><th class="p-3">Qty</th><th class="p-3">Revenue</th><th class="p-3">Est. COGS</th><th class="p-3">Gross profit</th></tr></thead><tbody class="divide-y">@forelse ($summary['top_items'] as $item)<tr><td class="p-3 font-semibold">{{ $item['item_name'] }}</td><td class="p-3">{{ $item['qty_sold'] }}</td><td class="p-3">RM {{ number_format($item['revenue'],2) }}</td><td class="p-3">RM {{ number_format($item['estimated_cogs'],2) }}</td><td class="p-3 font-bold">RM {{ number_format($item['gross_profit'],2) }}</td></tr>@empty<tr><td colspan="5" class="p-8 text-center text-slate-500">No item sales in this date range.</td></tr>@endforelse</tbody></table></div></article>
    </section>
</div>
