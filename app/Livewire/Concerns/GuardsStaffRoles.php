<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\StaffRole;
use App\Models\User;

trait GuardsStaffRoles
{
    public function boot(): void
    {
        $actor = auth()->user();

        abort_unless(
            $actor instanceof User
                && $actor->is_active
                && $actor->deleted_at === null
                && $actor->hasRole($this->allowedStaffRoles()),
            403,
            'Your staff role cannot access this workspace.',
        );
    }

    /**
     * @return list<StaffRole>
     */
    abstract protected function allowedStaffRoles(): array;
}
