<div class="mx-auto max-w-7xl space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="workspace-title">Staff & roles</h1>
            <p class="workspace-description">
                Create staff sign-ins, assign a workspace role, and disable access when someone leaves.
            </p>
        </div>
        <button
            type="button"
            wire:click="createStaff"
            class="workspace-button workspace-button--primary shrink-0"
        >
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
            Add staff member
        </button>
    </header>

    @if (session('status'))
        <div role="status" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
            {{ session('status') }}
        </div>
    @endif

    @error('staff')
        <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">{{ $message }}</div>
    @enderror

    <section class="workspace-table">
        <div class="flex flex-col gap-3 border-b border-slate-200 bg-slate-50/70 p-4 sm:flex-row sm:items-center">
            <label class="relative block flex-1">
                <span class="sr-only">Search staff</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m16 16 4 4" /></svg>
                <input
                    type="search"
                    wire:model.live.debounce.250ms="search"
                    placeholder="Search name, username or email"
                    class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100"
                >
            </label>
            <label class="sm:w-56">
                <span class="sr-only">Filter by role</span>
                <select wire:model.live="roleFilter" class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                    <option value="">All roles</option>
                    @foreach ($roles as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="w-full overflow-x-auto" tabindex="0" role="region" aria-label="Staff accounts table">
            <table class="w-full min-w-[760px] text-left">
                <thead class="bg-white text-xs font-semibold text-slate-500">
                    <tr class="border-b border-slate-100">
                        <th scope="col" class="px-5 py-3">Staff member</th>
                        <th scope="col" class="px-5 py-3">Role</th>
                        <th scope="col" class="px-5 py-3">Last sign-in</th>
                        <th scope="col" class="px-5 py-3">Access</th>
                        <th scope="col" class="px-5 py-3 text-right">Manage</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($staffMembers as $staff)
                        <tr wire:key="staff-{{ $staff->id }}" class="group hover:bg-slate-50/80">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-workspace-inverse text-xs font-bold text-white">
                                        {{ mb_strtoupper(mb_substr($staff->name, 0, 1)) }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-bold text-slate-900">
                                            {{ $staff->name }}
                                            @if ($staff->id === $currentStaffId)
                                                <span class="ml-1 text-xs font-medium text-slate-400">You</span>
                                            @endif
                                        </p>
                                        <p class="truncate text-xs text-slate-500">{{ $staff->username }}{{ $staff->email ? ' · '.$staff->email : '' }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                <span @class([
                                    'inline-flex rounded-full px-2.5 py-1 text-xs font-bold',
                                    'bg-violet-100 text-violet-800' => $staff->role === \App\Enums\StaffRole::SUPER_ADMIN,
                                    'bg-sky-100 text-sky-800' => $staff->role === \App\Enums\StaffRole::MANAGER,
                                    'bg-emerald-100 text-emerald-800' => $staff->role === \App\Enums\StaffRole::CASHIER,
                                    'bg-amber-100 text-amber-900' => $staff->role === \App\Enums\StaffRole::WAITER,
                                    'bg-orange-100 text-orange-900' => $staff->role === \App\Enums\StaffRole::KITCHEN,
                                ])>{{ $staff->role->label() }}</span>
                            </td>
                            <td class="px-5 py-4 text-sm text-slate-600">
                                {{ $staff->last_login_at?->diffForHumans() ?? 'Never' }}
                            </td>
                            <td class="px-5 py-4">
                                <span @class([
                                    'inline-flex items-center gap-1.5 text-xs font-semibold',
                                    'text-emerald-700' => $staff->is_active,
                                    'text-slate-500' => ! $staff->is_active,
                                ])>
                                    <span @class(['size-1.5 rounded-full', 'bg-emerald-500' => $staff->is_active, 'bg-slate-400' => ! $staff->is_active])></span>
                                    {{ $staff->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="px-5 py-4">
                                @if ($canManageStaff($staff))
                                <div class="flex justify-end gap-2">
                                    <button type="button" wire:click="editStaff({{ $staff->id }})" class="min-h-9 rounded-lg px-3 text-xs font-bold text-slate-700 hover:bg-slate-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                                        Edit credentials
                                    </button>
                                    @if ($staff->id !== $currentStaffId)
                                        <button
                                            type="button"
                                            wire:click="toggleActive({{ $staff->id }})"
                                            wire:confirm="Change access for {{ $staff->name }}?"
                                            class="min-h-9 rounded-lg px-3 text-xs font-bold text-slate-500 hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                                        >{{ $staff->is_active ? 'Deactivate' : 'Activate' }}</button>
                                    @endif
                                </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-14 text-center">
                                <p class="text-sm font-bold text-slate-800">No staff members match that search.</p>
                                <p class="mt-1 text-xs text-slate-500">Clear the search or choose another role.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <footer class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            {{ $staffMembers->count() }} staff {{ $staffMembers->count() === 1 ? 'account' : 'accounts' }}
        </footer>
    </section>

    @if ($formOpen)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="staff-form-title" wire:keydown.escape="closeForm">
            <div class="workspace-dialog w-full max-w-2xl">
                <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-5">
                    <div>
                        <h2 id="staff-form-title" class="text-lg font-black tracking-tight text-slate-950">{{ $editingId ? 'Edit staff credentials' : 'Create staff account' }}</h2>
                        <p class="mt-1 text-xs text-slate-500">Passwords and PINs are stored as hashes and never shown again.</p>
                    </div>
                    <button type="button" wire:click="closeForm" class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100" aria-label="Close form">✕</button>
                </header>

                <form wire:submit="saveStaff" class="touch-sheet-body space-y-5 px-6 py-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="staff-name" class="mb-1.5 block text-xs font-bold text-slate-700">Full name</label>
                            <input id="staff-name" wire:model="name" type="text" maxlength="120" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('name') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="staff-username" class="mb-1.5 block text-xs font-bold text-slate-700">Username</label>
                            <input id="staff-username" wire:model="username" type="text" maxlength="60" autocomplete="off" required class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('username') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="staff-email" class="mb-1.5 block text-xs font-bold text-slate-700">Email <span class="font-normal text-slate-400">optional</span></label>
                            <input id="staff-email" wire:model="email" type="email" maxlength="150" autocomplete="off" class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            @error('email') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="staff-role" class="mb-1.5 block text-xs font-bold text-slate-700">Workspace role</label>
                            <select id="staff-role" wire:model="role" required class="min-h-11 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                @foreach ($assignableRoles as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('role') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <p class="text-xs font-bold text-slate-800">{{ $editingId ? 'Reset password' : 'Login password' }}</p>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $editingId ? 'Leave blank to keep the current password.' : 'Use at least 8 characters.' }}</p>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="staff-password" class="sr-only">Password</label>
                                <input id="staff-password" wire:model="password" type="password" autocomplete="new-password" placeholder="{{ $editingId ? 'New password (optional)' : 'Password' }}" class="min-h-11 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                                @error('password') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="staff-password-confirm" class="sr-only">Confirm password</label>
                                <input id="staff-password-confirm" wire:model="password_confirmation" type="password" autocomplete="new-password" placeholder="Confirm password" class="min-h-11 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-[1fr_auto] sm:items-end">
                        <div>
                            <label for="staff-pin" class="mb-1.5 block text-xs font-bold text-slate-700">Manager override PIN <span class="font-normal text-slate-400">6 digits · manager and owner roles only</span></label>
                            <input id="staff-pin" wire:model="pin_code" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="new-password" placeholder="{{ $editingId ? 'Leave blank to keep current PIN' : 'Optional PIN' }}" class="min-h-11 w-full rounded-lg border border-slate-200 px-3 text-sm tracking-[0.3em] outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100 sm:max-w-xs">
                            @error('pin_code') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                        <label class="flex min-h-11 items-center gap-2 text-sm font-semibold text-slate-700">
                            <input type="checkbox" wire:model="is_active" class="size-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                            Account active
                        </label>
                    </div>
                    @error('is_active') <p class="-mt-3 text-xs text-rose-700">{{ $message }}</p> @enderror

                    <footer class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                        <button type="button" wire:click="closeForm" class="min-h-10 rounded-lg px-4 text-sm font-bold text-slate-600 hover:bg-slate-100">Cancel</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="saveStaff" class="workspace-button workspace-button--primary">
                            <span wire:loading.remove wire:target="saveStaff">{{ $editingId ? 'Save changes' : 'Create account' }}</span>
                            <span wire:loading wire:target="saveStaff">Saving…</span>
                        </button>
                    </footer>
                </form>
            </div>
        </div>
    @endif
</div>
