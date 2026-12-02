<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user();

        if ($staff !== null && $staff->is_active && $staff->deleted_at === null) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('staff.login')
            ->with('error', 'Your staff account is inactive. Please contact a manager.');
    }
}
