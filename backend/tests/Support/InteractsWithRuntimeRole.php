<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lets a test act as the restricted runtime role (portak_app: NOSUPERUSER, NOBYPASSRLS, non-owner) on the SAME
 * connection that RefreshDatabase wraps in a transaction, so rows created as the test user are visible and row-level
 * security is really enforced. A superuser/BYPASSRLS test user cannot show RLS working: always switch first.
 *
 * Setup data is created as the test user (RLS bypassed); `useRuntimeRole()` then switches; `asOwner()` switches back
 * briefly. The test database user must be a superuser or hold BYPASSRLS (CI uses a superuser, local runs use the
 * owner role from docs/08).
 */
trait InteractsWithRuntimeRole
{
    protected function requirePostgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row-level security needs PostgreSQL.');
        }
    }

    protected function runtimeRole(): string
    {
        return (string) config('portak_database.runtime_role', 'portak_app');
    }

    /** Creates the role when missing (rolled back with the test), grants DML on every table, then switches to it. */
    protected function useRuntimeRole(): void
    {
        $this->requirePostgres();
        $role = $this->runtimeRole();

        $exists = DB::selectOne('select 1 as x from pg_roles where rolname = ?', [$role]);
        if ($exists === null) {
            try {
                DB::unprepared('CREATE ROLE "'.$role.'" LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS');
            } catch (Throwable $e) {
                $this->fail('The runtime role "'.$role.'" does not exist and could not be created. Provision it with database/provisioning/postgres-roles.sql (docs/08).');
            }
        }

        DB::unprepared('GRANT USAGE ON SCHEMA public TO "'.$role.'"');
        DB::unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO "'.$role.'"');
        DB::unprepared('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO "'.$role.'"');

        $this->beforeApplicationDestroyed(function (): void {
            try {
                DB::unprepared('RESET ROLE');
            } catch (Throwable) {
                // the surrounding transaction was already rolled back, which also resets the role
            }
        });

        DB::unprepared('SET ROLE "'.$role.'"');
    }

    protected function useOwnerRole(): void
    {
        DB::unprepared('RESET ROLE');
    }

    /** Runs $callback as the (RLS-bypassing) test user, then returns to the runtime role. */
    protected function asOwner(callable $callback): mixed
    {
        DB::unprepared('RESET ROLE');
        try {
            return $callback();
        } finally {
            DB::unprepared('SET ROLE "'.$this->runtimeRole().'"');
        }
    }

    /** The statement must be refused by the database. Runs inside a savepoint so the test transaction survives. */
    protected function assertDatabaseRefuses(callable $statement, string $message = ''): void
    {
        try {
            DB::transaction($statement);
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail($message !== '' ? $message : 'The database was expected to refuse the statement.');
    }

    /**
     * Runs $callback with the given transaction-local RLS settings inside a savepoint. Settings are cleared afterwards;
     * if the callback throws, the savepoint rollback restores them too.
     *
     * @param  array<string, string>  $settings  e.g. ['app.current_org' => '3', 'app.platform_access' => 'on']
     */
    protected function withRls(array $settings, callable $callback): mixed
    {
        $all = array_fill_keys(['app.current_user', 'app.current_org', 'app.audience', 'app.platform_access', 'app.subject_user'], '') + [];
        $all['app.platform_access'] = 'off';
        $all = array_merge($all, $settings);

        return DB::transaction(function () use ($all, $callback): mixed {
            foreach ($all as $name => $value) {
                DB::select('select set_config(?, ?, true)', [$name, $value]);
            }

            $result = $callback();

            foreach (array_keys($all) as $name) {
                DB::select('select set_config(?, ?, true)', [$name, '']);
            }

            return $result;
        });
    }
}
