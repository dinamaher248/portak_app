<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\System;

use App\Modules\System\Services\HealthCheckService;
use Tests\TestCase;

/**
 * Guards the service contract itself (not just the HTTP layer): when the database check fails the
 * top-level status must change from 'ok' to 'degraded'. A previous bug merged the arrays with `+`,
 * which kept the liveness 'ok' and made the controller answer 200.
 */
class HealthCheckServiceTest extends TestCase
{
    public function test_readiness_is_ok_when_the_database_is_available(): void
    {
        $report = app(HealthCheckService::class)->readiness();

        $this->assertSame('ok', $report['status']);
        $this->assertSame('ok', $report['checks']['database']['status']);
    }

    public function test_readiness_is_degraded_when_the_connection_is_not_configured(): void
    {
        config(['database.default' => 'service_test_missing_connection']);

        $report = app(HealthCheckService::class)->readiness();

        $this->assertSame('degraded', $report['status']);
        $this->assertSame('error', $report['checks']['database']['status']);
    }

    public function test_report_contains_no_exception_details_when_the_database_is_down(): void
    {
        config(['database.default' => 'service_test_missing_connection']);

        $encoded = (string) json_encode(app(HealthCheckService::class)->readiness());

        $this->assertStringNotContainsString('service_test_missing_connection', $encoded);
        $this->assertStringNotContainsString('InvalidArgumentException', $encoded);
        $this->assertStringNotContainsString('not configured', $encoded);
    }

    public function test_liveness_does_not_depend_on_the_database(): void
    {
        config(['database.default' => 'service_test_missing_connection']);

        $this->assertSame('ok', app(HealthCheckService::class)->liveness()['status']);
    }
}
