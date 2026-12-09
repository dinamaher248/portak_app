<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    /** Strings that must never appear in a readiness response, whatever the failure. */
    private const FORBIDDEN_IN_RESPONSE = [
        'InvalidArgumentException',
        'PDOException',
        'QueryException',
        'SQLSTATE',
        'not configured',
        'does not exist',
        'secret-password-must-not-leak',
        'secret-user-must-not-leak',
    ];

    public function test_liveness_returns_standard_json_envelope(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'message',
                'data' => ['status', 'service', 'version', 'timestamp'],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.version', 'v1')
            ->assertJsonMissingPath('data.environment');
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

        $response = $this->getJson('/api/v1/health/ready')
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'service_unavailable')
            ->assertJsonPath('data.status', 'degraded')
            ->assertJsonPath('data.checks.database.status', 'error')
            ->assertJsonMissingPath('data.checks.database.error');

        $this->assertResponseHasNoFailureDetails($response->getContent());
    }

    public function test_readiness_returns_503_when_sqlite_database_file_is_missing(): void
    {
        config([
            'database.connections.unavailable_sqlite' => [
                'driver' => 'sqlite',
                'database' => sys_get_temp_dir().'/portak-no-such-dir-'.uniqid('', true).'/missing.sqlite',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.default' => 'unavailable_sqlite',
        ]);

        $response = $this->getJson('/api/v1/health/ready')
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.status', 'degraded')
            ->assertJsonPath('data.checks.database.status', 'error');

        $this->assertResponseHasNoFailureDetails($response->getContent());
    }

    public function test_readiness_returns_503_when_database_server_refuses_the_connection(): void
    {
        // Nothing listens on port 1, so the connection attempt fails at connect time.
        // The fake credentials must never be reflected in the response.
        config([
            'database.connections.unavailable_pgsql' => [
                'driver' => 'pgsql',
                'host' => '127.0.0.1',
                'port' => '1',
                'database' => 'portak_unreachable',
                'username' => 'secret-user-must-not-leak',
                'password' => 'secret-password-must-not-leak',
                'charset' => 'utf8',
                'prefix' => '',
                'search_path' => 'public',
                'sslmode' => 'prefer',
            ],
            'database.default' => 'unavailable_pgsql',
        ]);

        $response = $this->getJson('/api/v1/health/ready')
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'service_unavailable')
            ->assertJsonPath('data.status', 'degraded')
            ->assertJsonPath('data.checks.database.status', 'error');

        $this->assertResponseHasNoFailureDetails($response->getContent());
        $this->assertStringNotContainsString('127.0.0.1', (string) $response->getContent());
        $this->assertStringNotContainsString('portak_unreachable', (string) $response->getContent());
    }

    public function test_liveness_stays_ok_when_database_is_down(): void
    {
        config(['database.default' => 'connection_that_does_not_exist']);

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('data.status', 'ok');
    }

    public function test_unversioned_api_path_is_not_served(): void
    {
        $this->getJson('/api/health')->assertNotFound();
    }

    private function assertResponseHasNoFailureDetails(string|false $content): void
    {
        $body = (string) $content;

        foreach (self::FORBIDDEN_IN_RESPONSE as $needle) {
            $this->assertStringNotContainsString($needle, $body, "Response leaked failure detail: {$needle}");
        }
    }
}
