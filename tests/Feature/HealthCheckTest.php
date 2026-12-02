<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_public_health_endpoint_reports_only_status(): void
    {
        $this->getJson('/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_unhealthy_endpoint_keeps_database_diagnostics_private(): void
    {
        config(['session.driver' => 'array']);
        DB::shouldReceive('connection')->once()->with('sqlsrv')->andThrow(new RuntimeException('Internal database diagnostic'));

        $this->getJson('/health')
            ->assertStatus(503)
            ->assertExactJson(['status' => 'error']);
    }
}
