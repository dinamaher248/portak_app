<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_liveness_returns_standard_json_envelope(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'message',
                'data' => ['status', 'service', 'environment', 'version', 'timestamp'],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.version', 'v1');
    }

    public function test_readiness_reports_database_ok(): void
    {
        $this->getJson('/api/v1/health/ready')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.checks.database.status', 'ok');
    }

    public function test_readiness_returns_503_without_leaking_details_when_database_is_down(): void
    {
        config(['database.default' => 'connection_that_does_not_exist']);

        $this->getJson('/api/v1/health/ready')
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'service_unavailable')
            ->assertJsonPath('data.checks.database.status', 'error')
            ->assertJsonMissingPath('data.checks.database.error');
    }

    public function test_unversioned_api_path_is_not_served(): void
    {
        $this->getJson('/api/health')->assertNotFound();
    }
}
