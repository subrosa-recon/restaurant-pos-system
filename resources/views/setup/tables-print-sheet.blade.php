<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ config('restaurant.name') }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #f5f7f6;
            color: #172b2a;
            font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            max-width: 210mm;
            margin: 0 auto;
            padding: 1.25rem 1rem 0;
        }
        .toolbar h1 { margin: 0; font-size: 1.25rem; font-weight: 750; letter-spacing: -0.02em; }
        .toolbar p { margin: 0.35rem 0 0; font-size: 0.875rem; color: #526562; }
        .print-button {
            min-height: 2.75rem;
            border: 0;
            border-radius: 0.6rem;
            background: #0b625a;
            color: #fff;
            padding: 0 1.1rem;
            font-size: 0.875rem;
            font-weight: 650;
            cursor: pointer;
        }
        .print-button:hover { background: #084c46; }
        .print-button:focus-visible { outline: 2px solid #0b625a; outline-offset: 3px; }
        .sheet {
            width: min(calc(100% - 2rem), 210mm);
            margin: 1.25rem auto 2rem;
            padding: clamp(0.75rem, 3vw, 8mm);
            background: #fff;
            border: 1px solid #dce4e2;
            border-radius: 0.75rem;
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6mm;
        }
        .card {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            min-height: 82mm;
            border: 1px dashed #94a3b8;
            border-radius: 4mm;
            padding: 6mm 5mm;
            text-align: center;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .brand {
            font-size: 7pt;
            font-weight: 800;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: #0b625a;
        }
        .table-number {
            margin-top: 1mm;
            font-size: 22pt;
            font-weight: 900;
            letter-spacing: -0.03em;
            line-height: 1;
        }
        .zone { margin-top: 1mm; font-size: 8pt; font-weight: 600; color: #64748b; }
        .qr {
            display: grid;
            place-items: center;
            width: 42mm;
            height: 42mm;
            margin: 3mm auto;
        }
        .qr svg { width: 100%; height: 100%; display: block; }
        .instruction { font-size: 9pt; font-weight: 800; }
        .sub { margin-top: 1mm; font-size: 7pt; color: #64748b; }
        .url {
            margin-top: 2mm;
            max-width: 100%;
            font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
            font-size: 5.5pt;
            color: #526562;
            overflow-wrap: anywhere;
        }
        .empty {
            grid-column: 1 / -1;
            padding: 16mm;
            text-align: center;
            border: 1px dashed #cbd5e1;
            border-radius: 4mm;
            color: #64748b;
            font-size: 0.9rem;
        }
        @media screen and (max-width: 36rem) {
            .grid { grid-template-columns: minmax(0, 1fr); gap: 0.75rem; }
        }
        @page { size: A4; margin: 0; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { width: auto; margin: 0; padding: 8mm; border: 0; border-radius: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <h1>{{ config('restaurant.name') }} · Table QR tent cards</h1>
            <p>{{ $cards->count() }} active {{ $cards->count() === 1 ? 'table' : 'tables' }} · A4 print sheet</p>
        </div>
        <button type="button" class="print-button" onclick="window.print()">Print sheet</button>
    </div>

    <main class="sheet">
        <div class="grid">
            @forelse ($cards as $card)
                <article class="card">
                    <div>
                        <p class="brand">{{ config('restaurant.name') }}</p>
                        <p class="table-number">{{ $card['table']->table_number }}</p>
                        <p class="zone">{{ $card['table']->zone }} · {{ $card['table']->capacity }} seats</p>
                    </div>

                    <div class="qr" role="img" aria-label="QR code for table {{ $card['table']->table_number }}">
                        {!! $card['svg'] !!}
                    </div>

                    <div>
                        <p class="instruction">Scan to order at {{ $card['table']->table_number }}</p>
                        <p class="sub">No account needed · opens the menu instantly</p>
                        <p class="url">{{ $card['url'] }}</p>
                    </div>
                </article>
            @empty
                <p class="empty">No active dining tables are configured yet. Add a table in Setup → Tables &amp; QR.</p>
            @endforelse
        </div>
    </main>
</body>
</html>
