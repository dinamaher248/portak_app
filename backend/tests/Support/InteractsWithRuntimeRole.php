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

        $this->grantRuntimeAccess($role);

        $this->beforeApplicationDestroyed(function (): void {
            try {
                DB::unprepared('RESET ROLE');
            } catch (Throwable) {
                // the surrounding transaction was already rolled back, which also resets the role
            }
        });

        DB::unprepared('SET ROLE "'.$role.'"');
    }

    /**
     * Grants only what is missing, table by table, never on the `migrations` ledger (the provisioning script withholds it
     * from the runtime role, and a test user that is not its owner could not grant it anyway). A table the test user
     * cannot grant on is skipped: a test that really needs it then fails with a clear permission error.
     */
    private function grantRuntimeAccess(string $role): void
    {
        try {
            DB::transaction(fn () => DB::unprepared('GRANT USAGE ON SCHEMA public TO "'.$role.'"'));
        } catch (Throwable) {
            // already usable, or not ours to grant
        }

        $tables = DB::select("select c.relname as name from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relkind in ('r', 'p') and c.relname <> 'migrations'");
        // Append-only and reference tables: the runtime role gets only what production gives it.
        $restricted = ['audit_logs' => ['SELECT', 'INSERT'], 'countries' => ['SELECT'], 'currencies' => ['SELECT'],
            // Step 08: money tables are append-only for the runtime role (see postgres-roles.sql)
            'wallet_ledger_entries' => ['SELECT', 'INSERT'], 'wallet_deduction_approvals' => ['SELECT', 'INSERT'], 'payments' => ['SELECT', 'INSERT'], 'charge_approvals' => ['SELECT', 'INSERT'],
            // Step 09: append-only threads, items and events; never-deleted sourcing and B/L records
            'sourcing_clarifications' => ['SELECT', 'INSERT'], 'sourcing_quotation_items' => ['SELECT', 'INSERT'], 'shipment_tracking_events' => ['SELECT', 'INSERT'],
            'sourcing_requests' => ['SELECT', 'INSERT', 'UPDATE'], 'sourcing_assignments' => ['SELECT', 'INSERT', 'UPDATE'], 'sourcing_quotations' => ['SELECT', 'INSERT', 'UPDATE'],
            'sourcing_adoptions' => ['SELECT', 'INSERT', 'UPDATE'], 'bills_of_lading' => ['SELECT', 'INSERT', 'UPDATE']];

        foreach ($tables as $table) {
            $quoted = '"'.str_replace('"', '""', (string) $table->name).'"';
            $privileges = $restricted[(string) $table->name] ?? ['SELECT', 'INSERT', 'UPDATE', 'DELETE'];

            $missing = false;
            foreach ($privileges as $privilege) {
                $has = DB::selectOne('select has_table_privilege(?, ?, ?) as ok', [$role, 'public.'.$quoted, $privilege]);
                if ($has === null || ! $has->ok) {
                    $missing = true;
                    break;
                }
            }
            if (! $missing) {
                continue;
            }

            try {
                DB::transaction(fn () => DB::unprepared('GRANT '.implode(', ', $privileges).' ON public.'.$quoted.' TO "'.$role.'"'));
            } catch (Throwable) {
                // not grantable by this user
            }
        }

        $sequences = DB::select("select c.relname as name from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relkind = 'S'");
        foreach ($sequences as $sequence) {
            $quoted = '"'.str_replace('"', '""', (string) $sequence->name).'"';
            $has = DB::selectOne("select has_sequence_privilege(?, ?, 'USAGE,SELECT') as ok", [$role, 'public.'.$quoted]);
            if ($has !== null && $has->ok) {
                continue;
            }
            try {
                DB::transaction(fn () => DB::unprepared('GRANT USAGE, SELECT ON SEQUENCE public.'.$quoted.' TO "'.$role.'"'));
            } catch (Throwable) {
                // not grantable by this user
            }
        }
    }

    protected function useOwnerRole(): void
    {
        $this->requirePostgres();
        DB::unprepared('RESET ROLE');
    }

    /** Runs $callback as the (RLS-bypassing) test user, then returns to the runtime role. */
    protected function asOwner(callable $callback): mixed
    {
        $this->requirePostgres();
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
