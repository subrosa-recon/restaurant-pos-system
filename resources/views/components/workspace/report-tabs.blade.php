@props(['current'])

<nav class="flex flex-wrap items-center gap-2" aria-label="Report sections">
    @foreach (['reports.index' => 'Sales report', 'reports.audit-logs' => 'Audit logs'] as $route => $label)
        <a href="{{ route($route) }}" wire:navigate class="workspace-filter"
            @if ($route === $current) aria-current="page" @endif>
            {{ $label }}
        </a>
    @endforeach
</nav>
