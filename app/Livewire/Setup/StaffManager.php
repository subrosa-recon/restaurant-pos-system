<?php

declare(strict_types=1);

namespace App\Livewire\Setup;

use App\Enums\StaffRole;
use App\Livewire\Setup\Concerns\GuardsSetupAccess;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Staff & Role Credentials')]
class StaffManager extends Component
{
    use GuardsSetupAccess;

    public string $search = '';

    public string $roleFilter = '';

    public bool $formOpen = false;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public string $role = 'waiter';

    public string $password = '';

    public string $password_confirmation = '';

    public string $pin_code = '';

    public bool $is_active = true;

    public function createStaff(): void
    {
        $this->resetForm();
        $this->formOpen = true;
    }

    public function editStaff(int $userId): void
    {
        $staff = User::query()->findOrFail($userId);
        $this->guardCanManage($staff);

        $this->editingId = $staff->id;
        $this->name = $staff->name;
        $this->username = $staff->username;
        $this->email = $staff->email ?? '';
        $this->role = $staff->role->value;
        $this->is_active = $staff->is_active;
        $this->password = '';
        $this->password_confirmation = '';
        $this->pin_code = '';
        $this->formOpen = true;
        $this->resetValidation();
    }

    public function saveStaff(): void
    {
        try {
            $this->persistStaff();
        } finally {
            $this->reset('password', 'password_confirmation', 'pin_code');
        }
    }

    private function persistStaff(): void
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->is_active, 403);

        $staff = $this->editingId === null
            ? null
            : User::query()->findOrFail($this->editingId);

        if ($staff !== null) {
            $this->guardCanManage($staff);
        }

        $role = StaffRole::tryFrom($this->role);

        if ($role === null) {
            $this->addError('role', 'Choose a valid staff role.');

            return;
        }

        if ($actor->role === StaffRole::MANAGER) {
            $editingSelf = $staff?->id === $actor->id;
            if (($editingSelf && $role !== $actor->role)
                || (! $editingSelf && in_array($role, [StaffRole::SUPER_ADMIN, StaffRole::MANAGER], true))) {
                $this->addError('role', 'Only the owner can assign or change management roles.');

                return;
            }
        }

        if ($staff !== null && $staff->id === $actor->id && ! $this->is_active) {
            $this->addError('is_active', 'You cannot deactivate your own staff account.');

            return;
        }

        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'username' => [
                'required',
                'string',
                'alpha_dash',
                'max:60',
                Rule::unique('users', 'username')->ignore($staff?->id),
            ],
            'email' => [
                'nullable',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($staff?->id),
            ],
            'role' => ['required', Rule::in(StaffRole::values())],
            'password' => $staff === null
                ? ['required', 'string', 'min:8', 'confirmed', 'max:120']
                : ['nullable', 'string', 'min:8', 'confirmed', 'max:120'],
            'password_confirmation' => $staff === null ? ['required'] : ['nullable'],
            'pin_code' => ['nullable', 'digits:6'],
            'is_active' => ['required', 'boolean'],
        ];

        $validated = $this->validate($rules);
        $oldValues = $staff === null ? null : [
            'name' => $staff->name,
            'username' => $staff->username,
            'email' => $staff->email,
            'role' => $staff->role->value,
            'is_active' => $staff->is_active,
        ];

        $attributes = [
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => filled($validated['email']) ? $validated['email'] : null,
            'role' => $role,
            'is_active' => (bool) $validated['is_active'],
        ];

        if (filled($validated['password'])) {
            $attributes['password'] = $validated['password'];
        }

        if (in_array($role, [StaffRole::SUPER_ADMIN, StaffRole::MANAGER], true)) {
            if (filled($validated['pin_code'])) {
                $attributes['pin_code'] = $validated['pin_code'];
            }
        } elseif ($staff === null || $staff->pin_code !== null) {
            $attributes['pin_code'] = null;
        }

        if ($staff === null) {
            $staff = User::query()->create($attributes);
            $action = 'staff.created';
        } else {
            $staff->fill($attributes)->save();
            $action = 'staff.updated';
        }

        $newValues = [
            'name' => $staff->name,
            'username' => $staff->username,
            'email' => $staff->email,
            'role' => $staff->role->value,
            'is_active' => $staff->is_active,
        ];

        if (filled($validated['password'])) {
            $newValues['password'] = '[REDACTED]';
        }

        if (filled($validated['pin_code'])) {
            $newValues['pin_code'] = '[REDACTED]';
        }

        AuditLog::record($action, $staff, $oldValues, $newValues, $actor->id);

        $this->formOpen = false;
        $this->resetForm();
        session()->flash('status', $action === 'staff.created' ? 'Staff account created.' : 'Staff account updated.');
    }

    public function toggleActive(int $userId): void
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->is_active, 403);

        $staff = User::query()->findOrFail($userId);
        $this->guardCanManage($staff);

        if ($staff->id === $actor->id) {
            $this->addError('staff', 'You cannot deactivate your own staff account.');

            return;
        }

        $oldValues = ['is_active' => $staff->is_active];
        $staff->forceFill(['is_active' => ! $staff->is_active])->save();

        AuditLog::record(
            'staff.status_toggled',
            $staff,
            $oldValues,
            ['is_active' => $staff->is_active],
            $actor->id,
        );

        session()->flash('status', $staff->is_active ? 'Staff account activated.' : 'Staff account deactivated.');
    }

    public function closeForm(): void
    {
        $this->formOpen = false;
        $this->resetForm();
    }

    public function render()
    {
        $actor = auth()->user();
        $staff = User::query()
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.str_replace(['%', '_'], ['[%]', '[_]'], trim($this->search)).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhere('username', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            })
            ->when($this->roleFilter !== '', fn (Builder $query): Builder => $query->where('role', $this->roleFilter))
            ->orderBy('name')
            ->get();

        return view('livewire.setup.staff-manager', [
            'staffMembers' => $staff,
            'roles' => StaffRole::options(),
            'assignableRoles' => $actor->role === StaffRole::SUPER_ADMIN
                ? StaffRole::options()
                : ($this->editingId === $actor->id
                    ? [StaffRole::MANAGER->value => StaffRole::MANAGER->label()]
                    : array_diff_key(StaffRole::options(), array_flip([StaffRole::SUPER_ADMIN->value, StaffRole::MANAGER->value]))),
            'currentStaffId' => $actor->id,
            'canManageStaff' => fn (User $staff): bool => $this->canManage($actor, $staff),
        ]);
    }

    private function guardCanManage(User $staff): void
    {
        $actor = auth()->user();

        abort_unless($actor instanceof User && $actor->is_active, 403);

        abort_unless($this->canManage($actor, $staff), 403);
    }

    private function canManage(User $actor, User $staff): bool
    {
        return $actor->role === StaffRole::SUPER_ADMIN
            || ($actor->role === StaffRole::MANAGER && ($actor->id === $staff->id || ! $staff->isManagement()));
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId',
            'name',
            'username',
            'email',
            'password',
            'password_confirmation',
            'pin_code',
        ]);
        $this->role = StaffRole::WAITER->value;
        $this->is_active = true;
        $this->resetValidation();
    }
}
