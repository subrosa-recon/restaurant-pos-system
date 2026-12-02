@php
    $staff = auth()->user();
    $workspace = $staff?->role?->defaultRoute();
    $destination = $workspace && \Illuminate\Support\Facades\Route::has($workspace)
        ? route($workspace)
        : route('staff.login');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-workspace.theme-head />
    <title>Access restricted · {{ config('restaurant.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="touch-workspace grid min-h-dvh place-items-center bg-workspace px-5 py-12 text-workspace-ink antialiased">
    <main class="w-full max-w-lg">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ url('/') }}" class="inline-flex min-w-0 items-center gap-3 text-sm font-bold">
                <span class="workspace-mark" aria-hidden="true">{{ mb_substr(config('restaurant.name'), 0, 1) }}</span>
                <span class="wrap-anywhere">{{ config('restaurant.name') }}</span>
            </a>
            <x-workspace.appearance />
        </div>

        <section class="workspace-surface p-5 sm:p-8">
            <h1 class="workspace-title">Access restricted</h1>
            <p class="workspace-description">
                Your {{ $staff?->role?->label() ?? 'staff' }} role does not have permission to open this section. If you need access, ask a manager to update your role.
            </p>
            <a href="{{ $destination }}" class="workspace-button workspace-button--primary mt-6 min-h-12">
                Return to My Workspace
            </a>
        </section>
    </main>
</body>
</html>
