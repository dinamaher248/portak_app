<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PostgreSQL only. Guards against objects that survive `migrate:fresh` (functions are NOT dropped by it)
 * and against a `down()` that leaves objects behind or drops them in an unsafe order.
 * Uses no database trait on purpose: it rebuilds the schema itself and leaves it migrated.
 */
final class MigrationRerunTest extends TestCase
{
    private const FUNCTIONS = [
        'otp_challenges_forward_only', 'auth_challenges_forward_only', 'organizations_guard',
        'permission_role_guard', 'organization_memberships_guard',
    ];

    protected function setUp(): void
    {
        $driver = $_SERVER['DB_CONNECTION'] ?? $_ENV['DB_CONNECTION'] ?? (getenv('DB_CONNECTION') ?: '');
        if ($driver !== 'pgsql') {
            $this->markTestSkipped('Needs PostgreSQL (DB_CONNECTION=pgsql).');
        }

        parent::setUp();
    }

    private function functionCount(): int
    {
        return (int) DB::scalar('select count(*) from pg_proc where proname in ('.implode(',', array_fill(0, count(self::FUNCTIONS), '?')).')', self::FUNCTIONS);
    }

    public function test_migrate_fresh_can_run_repeatedly_on_the_same_database(): void
    {
        foreach ([1, 2, 3] as $_) {
            $this->artisan('migrate:fresh')->assertExitCode(0);
            $this->assertSame(count(self::FUNCTIONS), $this->functionCount());
        }
    }

    public function test_down_removes_triggers_and_functions_and_up_can_be_repeated(): void
    {
        $this->artisan('migrate:fresh')->assertExitCode(0);

        $this->artisan('migrate:reset')->assertExitCode(0);
        $this->assertSame(0, $this->functionCount(), 'down() must drop the trigger functions');
        $this->assertSame(0, (int) DB::scalar("select count(*) from pg_trigger where tgname like '%forward_only'"));

        $this->artisan('migrate')->assertExitCode(0);
        $this->artisan('migrate:reset')->assertExitCode(0);
        $this->artisan('migrate')->assertExitCode(0);
        $this->assertSame(count(self::FUNCTIONS), $this->functionCount());
    }
}
