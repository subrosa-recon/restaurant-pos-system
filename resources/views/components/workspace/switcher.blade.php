@auth
    @php($stations = \App\Support\RolePermissions::navigationFor(auth()->user()->role))

    @if (count($stations) > 1)
        <details class="relative z-40" x-data x-on:livewire:navigating.window="$el.open = false" x-on:click.outside="$el.open = false" x-on:keydown.escape.prevent="$el.open = false; $refs.trigger.focus()">
            <summary x-ref="trigger" class="workspace-button workspace-button--secondary min-h-11 cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                Workspaces
                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
            </summary>
            <nav class="absolute right-0 mt-2 grid w-52 gap-0.5 rounded-xl border border-workspace-line bg-white p-1.5 shadow-lg" aria-label="Workspaces">
                @foreach ($stations as $station)
                    <a href="{{ route($station['route']) }}" class="workspace-nav-link max-lg:min-h-11" wire:navigate @if (request()->routeIs($station['route'])) aria-current="page" @endif>
                        {{ $station['label'] }}
                    </a>
                @endforeach
            </nav>
        </details>
    @endif
@endauth
