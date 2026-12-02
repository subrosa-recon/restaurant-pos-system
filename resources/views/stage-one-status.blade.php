@component('layouts.app', ['title' => 'Stage 1 · Foundation Ready'])
    <div class="mx-auto max-w-5xl space-y-6">

        {{-- Hero --}}
        <section class="overflow-hidden rounded-3xl bg-slate-900 p-6 text-white shadow-xl shadow-slate-900/10 sm:p-8">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                <div class="max-w-2xl">
                    <span class="inline-flex items-center gap-2 rounded-full bg-emerald-500/15 px-3 py-1 text-[11px] font-bold uppercase tracking-[0.16em] text-emerald-300 ring-1 ring-inset ring-emerald-400/20">
                        <span class="size-1.5 rounded-full bg-emerald-400"></span>
                        Stage 1 complete
                    </span>

                    <h1 class="mt-4 text-balance text-2xl font-black tracking-tight sm:text-3xl">
                        {{ config('restaurant.name') }} foundation is wired to MSSQL &amp; Livewire v4.
                    </h1>

                    <p class="mt-3 text-sm leading-relaxed text-slate-300">
                        Database connectivity, canonical domain enums, four base layout shells and the health
                        probe are in place. Business modules begin in Stage 2.
                    </p>
                </div>

                <div class="flex shrink-0 flex-col gap-2 sm:items-end">
                    <a
                        href="{{ url('/health') }}"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-500 px-4 py-2.5 text-sm font-bold text-slate-950 transition hover:bg-emerald-400"
                    >
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12h4l2-6 4 12 2-6h6" /></svg>
                        Open /health
                    </a>
                    <a
                        href="{{ route('staff.login') }}"
                        class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/15 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-white/10"
                    >
                        Staff sign in
                    </a>

                    <code class="rounded-xl bg-white/5 px-3 py-2 font-mono text-[11px] text-slate-300 ring-1 ring-inset ring-white/10">
                        php artisan restaurant:verify-stage1
                    </code>
                </div>
            </div>
        </section>

        {{-- Foundation cards --}}
        <section class="grid gap-4 sm:grid-cols-2">
            @php
                $cards = [
                    ['title' => 'Microsoft SQL Server', 'body' => 'sqlsrv + pdo_sqlsrv drivers, encrypted TLS connection, UTF-8 charset and trust-server-certificate controls.', 'accent' => 'emerald'],
                    ['title' => 'Livewire v4', 'body' => 'SPA navigation, progress bar, published configuration and automatic asset injection for reactive screens.', 'accent' => 'sky'],
                    ['title' => 'Canonical domain enums', 'body' => 'Staff roles, order types, order statuses, payment statuses and payment methods share one PHP contract.', 'accent' => 'amber'],
                    ['title' => 'Four layout shells', 'body' => 'Customer QR, staff back-office, touch POS and high-contrast KDS layouts with 80mm thermal print support.', 'accent' => 'violet'],
                ];
            @endphp

            @foreach ($cards as $card)
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <span @class([
                        'inline-flex size-9 items-center justify-center rounded-xl',
                        'bg-emerald-100 text-emerald-700' => $card['accent'] === 'emerald',
                        'bg-sky-100 text-sky-700' => $card['accent'] === 'sky',
                        'bg-amber-100 text-amber-700' => $card['accent'] === 'amber',
                        'bg-violet-100 text-violet-700' => $card['accent'] === 'violet',
                    ])>
                        <span class="size-2 rounded-full bg-current"></span>
                    </span>
                    <h2 class="mt-3 text-sm font-bold tracking-tight text-slate-900">{{ $card['title'] }}</h2>
                    <p class="mt-1.5 text-xs leading-relaxed text-slate-600">{{ $card['body'] }}</p>
                </article>
            @endforeach
        </section>

        {{-- Next stage notice --}}
        <section class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-5">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Next: Stage 2 — MSSQL schema &amp; seeders</h2>
                    <p class="mt-1 text-xs text-slate-600">Users, roles, categories, menu items, tables, orders, shifts and inventory arrive next.</p>
                </div>
                <span class="inline-flex w-fit items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    Locked
                </span>
            </div>
        </section>
    </div>
@endcomponent
