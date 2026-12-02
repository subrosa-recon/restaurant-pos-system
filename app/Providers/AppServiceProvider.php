<?php

namespace App\Providers;

use App\Enums\StaffRole;
use App\Models\User;
use App\Support\RolePermissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(static function (User $user): ?bool {
            if (! $user->is_active || $user->deleted_at !== null) {
                return false;
            }

            return $user->role === StaffRole::SUPER_ADMIN ? true : null;
        });

        foreach (RolePermissions::allPermissions() as $permission) {
            Gate::define(
                $permission,
                static fn (User $user): bool => $user->is_active
                    && $user->deleted_at === null
                    && RolePermissions::can($user->role, $permission),
            );
        }
    }
}
