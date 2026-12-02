@php
    $layout = match ($workspace) {
        'pos' => 'layouts.pos',
        'kitchen' => 'layouts.kds',
        default => 'layouts.app',
    };
@endphp

@component($layout, ['title' => $title])
    <section class="mx-auto flex min-h-72 max-w-4xl flex-col justify-center">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold text-emerald-700">{{ config('restaurant.name') }}</p>
            <h1 class="mt-2 text-3xl font-black tracking-tight text-slate-950">{{ $title }}</h1>
            <p class="mt-3 text-sm leading-relaxed text-slate-600">{{ $description }}</p>
            <p class="mt-5 inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600">
                <span class="size-2 rounded-full bg-emerald-500"></span>
                Signed in as {{ auth()->user()->name }} · {{ auth()->user()->role->label() }}
            </p>
        </div>
    </section>
@endcomponent
