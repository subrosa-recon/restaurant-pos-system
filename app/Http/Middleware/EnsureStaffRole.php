<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\StaffRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403, 'Staff authentication is required to access this module.');
        }

        $roleNames = [];

        foreach ($roles as $role) {
            foreach (explode(',', $role) as $name) {
                $roleNames[] = trim($name);
            }
        }

        $allowedRoles = array_values(array_filter(array_map(
            static fn (string $role): ?StaffRole => StaffRole::tryFrom($role),
            $roleNames,
        )));

        if (! $user->hasRole($allowedRoles)) {
            abort(403, 'Your role ('.$user->role->label().') does not have access to this module.');
        }

        return $next($request);
    }
}
