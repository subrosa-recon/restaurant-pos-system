<?php

declare(strict_types=1);

namespace App\Livewire\Setup\Concerns;

use App\Models\User;

/**
 * Re-asserts management access on every Livewire request.
 *
 * Route middleware only guards the initial page load. Livewire actions are
 * posted to the shared update endpoint, so each component has to verify the
 * acting staff member again before mutating master data.
 */
trait GuardsSetupAccess
{
    public function boot(): void
    {
        $actor = auth()->user();

        abort_unless(
            $actor instanceof User
                && $actor->is_active
                && $actor->deleted_at === null
                && $actor->isManagement(),
            403,
            'Your role is not permitted to manage restaurant setup.',
        );
    }
}
