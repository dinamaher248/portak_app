<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Migration helper for row-level security (Step 03). Every tenant-owned table calls ONE of these in its migration.
 *
 * Policies read only the transaction-local settings written by RlsSession and the row itself. No SECURITY DEFINER
 * function and no application function is ever called from a policy. FORCE ROW LEVEL SECURITY is always set, so even
 * an owner without BYPASSRLS is subject to the policies (superusers and BYPASSRLS roles are not: the runtime must
 * never use one, see docs/08).
 *
 * Re-runnable by design (02A rule): every call first drops ALL existing policies of the table, then recreates the
 * exact set, so running a migration twice leaves the same state. No-op on non-PostgreSQL drivers.
 */
final class TenantRls
{
    public const CURRENT_ORG = "NULLIF(current_setting('app.current_org', true), '')::bigint";

    public const CURRENT_USER = "NULLIF(current_setting('app.current_user', true), '')::bigint";

    /** A user whose OWN authority is being evaluated (login, eligibility, token reconciliation). Server-set only. */
    public const SUBJECT_USER = "NULLIF(current_setting('app.subject_user', true), '')::bigint";

    public const PLATFORM = "COALESCE(current_setting('app.platform_access', true), 'off') = 'on'";

    /** Rows owned by an organisation: visible/writable inside that organisation (and to live platform staff). */
    public static function organizationOwned(string $table, string $column = 'organization_id', bool $platformAccess = true): void
    {
        $expr = self::orgExpr($column);
        self::apply($table, ['tenant_isolation' => ['ALL', self::withPlatform($expr, $platformAccess), self::withPlatform($expr, $platformAccess)]]);
    }

    /** Rows owned by one user (customers have no organisation): visible/writable to that user (and live platform staff). */
    public static function userOwned(string $table, string $column = 'owner_user_id', bool $platformAccess = true): void
    {
        $expr = self::userExpr($column);
        self::apply($table, ['tenant_isolation' => ['ALL', self::withPlatform($expr, $platformAccess), self::withPlatform($expr, $platformAccess)]]);
    }

    /** Rows handled by an organisation but also owned by a customer: either owner sees them. */
    public static function organizationOrUserOwned(string $table, string $organizationColumn = 'organization_id', string $userColumn = 'owner_user_id', bool $platformAccess = true): void
    {
        $expr = '('.self::orgExpr($organizationColumn).' OR '.self::userExpr($userColumn).')';
        self::apply($table, ['tenant_isolation' => ['ALL', self::withPlatform($expr, $platformAccess), self::withPlatform($expr, $platformAccess)]]);
    }

    /**
     * Exact policy set for tables with different read/write rules (e.g. organization_memberships).
     *
     * @param  array<string, array{0: string, 1: ?string, 2: ?string}>  $policies  name => [command, USING, WITH CHECK]
     */
    public static function custom(string $table, array $policies): void
    {
        self::apply($table, $policies);
    }

    /** Down-migration: drops the policies, then disables RLS. */
    public static function disable(string $table): void
    {
        if (! self::supported()) {
            return;
        }

        $t = self::ident($table);
        self::dropPolicies($table);
        DB::statement("ALTER TABLE {$t} NO FORCE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$t} DISABLE ROW LEVEL SECURITY");
    }

    public static function orgExpr(string $column): string
    {
        return self::ident($column).' = '.self::CURRENT_ORG;
    }

    public static function userExpr(string $column): string
    {
        return self::ident($column).' = '.self::CURRENT_USER;
    }

    /** @param array<string, array{0: string, 1: ?string, 2: ?string}> $policies */
    private static function apply(string $table, array $policies): void
    {
        if (! self::supported()) {
            return;
        }

        $t = self::ident($table);
        DB::statement("ALTER TABLE {$t} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$t} FORCE ROW LEVEL SECURITY");
        self::dropPolicies($table);

        foreach ($policies as $name => [$command, $using, $check]) {
            $command = strtoupper($command);
            if (! in_array($command, ['ALL', 'SELECT', 'INSERT', 'UPDATE', 'DELETE'], true)) {
                throw new InvalidArgumentException('Unsupported policy command.');
            }

            $sql = 'CREATE POLICY '.self::ident($name)." ON {$t} FOR {$command}";
            $sql .= $using === null ? '' : " USING ({$using})";
            $sql .= $check === null ? '' : " WITH CHECK ({$check})";
            DB::statement($sql);
        }
    }

    private static function dropPolicies(string $table): void
    {
        $names = DB::select('select policyname from pg_policies where schemaname = current_schema() and tablename = ?', [$table]);

        foreach ($names as $row) {
            DB::statement('DROP POLICY IF EXISTS '.self::ident((string) $row->policyname).' ON '.self::ident($table));
        }
    }

    private static function withPlatform(string $expr, bool $platformAccess): string
    {
        return $platformAccess ? "({$expr} OR ".self::PLATFORM.')' : $expr;
    }

    private static function supported(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    /** Identifiers come from migrations, never from input; still validated and quoted. */
    private static function ident(string $name): string
    {
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $name) !== 1) {
            throw new InvalidArgumentException('Invalid SQL identifier.');
        }

        return '"'.$name.'"';
    }
}
