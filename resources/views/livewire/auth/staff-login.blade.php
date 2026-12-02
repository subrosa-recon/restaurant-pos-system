<section class="mx-auto flex min-h-dvh w-full max-w-[31rem] flex-col justify-center px-4 pb-safe pt-[max(1.5rem,env(safe-area-inset-top))] sm:px-6 sm:py-12" aria-labelledby="sign-in-title">
    <div class="mb-5 flex min-w-0 items-center gap-3">
        <span class="workspace-mark" aria-hidden="true">{{ mb_substr(config('restaurant.name'), 0, 1) }}</span>
        <span class="min-w-0 flex-1 wrap-anywhere font-bold tracking-tight">{{ config('restaurant.name') }}</span>
        <x-workspace.appearance />
    </div>
    <div class="workspace-surface p-5 sm:p-8">
        <header class="mb-6">
            <h1 id="sign-in-title" class="workspace-title">Staff sign in</h1>
            <p class="workspace-description">Use the username and password provided by your manager.</p>
        </header>
            @if (session('error'))
                <div role="alert" class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">
                    {{ session('error') }}
                </div>
            @endif

            @if (session('status'))
                <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    {{ session('status') }}
                </div>
            @endif

            <form wire:submit="authenticate" class="space-y-5" novalidate>
                <div>
                    <label for="username" class="mb-2 block text-sm font-semibold text-slate-800">Username</label>
                    <input
                        id="username"
                        type="text"
                        wire:model="username"
                        autocomplete="username"
                        autocapitalize="none"
                        spellcheck="false"
                        maxlength="60"
                        required
                         aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}"
                        @class([
                             'workspace-field touch-large block min-h-12 w-full text-base lg:text-sm',
                             'border-rose-500' => $errors->has('username'),
                        ])
                        placeholder="e.g. cashier1"
                         @error('username') aria-describedby="username-error" @enderror
                    >
                    @error('username')
                        <p id="username-error" class="mt-2 text-sm font-medium text-rose-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="mb-2 block text-sm font-semibold text-slate-800">Password</label>
                    <input
                        id="password"
                        type="password"
                        wire:model="password"
                         autocomplete="current-password"
                         required
                         aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                         @error('password') aria-describedby="password-error" @enderror
                        @class([
                             'workspace-field touch-large block min-h-12 w-full text-base lg:text-sm',
                             'border-rose-500' => $errors->has('password'),
                        ])
                        placeholder="Enter your password"
                    >
                    @error('password')
                         <p id="password-error" class="mt-2 text-sm font-medium text-rose-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <label class="flex cursor-pointer items-center gap-3 py-1 text-sm text-slate-600">
                    <input type="checkbox" wire:model="remember" class="size-4 shrink-0 rounded">
                    Keep me signed in on this device
                </label>

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="authenticate"
                    class="workspace-button workspace-button--primary touch-large flex min-h-12 w-full disabled:cursor-wait"
                >
                    <span wire:loading.remove wire:target="authenticate">Sign in</span>
                    <span wire:loading wire:target="authenticate" role="status">Signing in…</span>
                </button>
            </form>

    </div>
    <p class="mt-4 text-center text-sm text-workspace-muted">Staff access only. Need an account? Ask your manager.</p>
</section>
