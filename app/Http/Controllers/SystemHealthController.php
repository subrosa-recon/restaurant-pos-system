<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Throwable;

/**
 * Public uptime probe. Detailed diagnostics belong in the operator CLI.
 */
class SystemHealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            $connected = DB::connection('sqlsrv')->selectOne('SELECT 1 AS healthy') !== null;
        } catch (Throwable) {
            $connected = false;
        }

        $healthy = $connected && extension_loaded('pdo_sqlsrv')
            && extension_loaded('sqlsrv') && class_exists(Livewire::class);

        return response()->json(['status' => $healthy ? 'ok' : 'error'], $healthy ? 200 : 503, [
            'Cache-Control' => 'no-store',
        ]);
    }
}
