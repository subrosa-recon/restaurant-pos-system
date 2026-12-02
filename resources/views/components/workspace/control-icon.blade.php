@props(['name'])

<svg {{ $attributes->class(['size-4 shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
    @switch($name)
        @case('close') <path d="m6 6 12 12M18 6 6 18" /> @break
        @case('minus') <path d="M5 12h14" /> @break
        @case('plus') <path d="M5 12h14M12 5v14" /> @break
    @endswitch
</svg>
