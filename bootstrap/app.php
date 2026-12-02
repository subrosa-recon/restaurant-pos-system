<?php

use App\Http\Middleware\EnsureStaffActive;
use App\Http\Middleware\EnsureStaffRole;
use App\Http\Middleware\ProtectWebResponses;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [ProtectWebResponses::class]);
        $middleware->redirectGuestsTo(fn (): string => route('staff.login'));
        $middleware->redirectUsersTo(fn (Request $request): string => route($request->user()->role->defaultRoute()));
        $middleware->alias([
            'staff.active' => EnsureStaffActive::class,
            'role' => EnsureStaffRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
