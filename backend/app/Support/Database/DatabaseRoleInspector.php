<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/** Reads the PostgreSQL role the connection currently acts as (current_user, so SET ROLE is honoured). */
final class DatabaseRoleInspector
{
    /** @return array{name: string, superuser: bool, bypass_rls: bool}|null null when the driver is not PostgreSQL */
    public function inspect(?string $connection = null): ?array
    {
        $db = DB::connection($connection);

        if ($db->getDriverName() !== 'pgsql') {
            return null;
        }

        $row = $db->selectOne('select rolname as name, rolsuper as superuser, rolbypassrls as bypass_rls from pg_roles where rolname = current_user');

        return $row === null ? null : ['name' => (string) $row->name, 'superuser' => (bool) $row->superuser, 'bypass_rls' => (bool) $row->bypass_rls];
    }

    /** True when row-level security policies apply to this connection (the only role the runtime may use). */
    public function isSubjectToRls(?string $connection = null): ?bool
    {
        $role = $this->inspect($connection);

        return $role === null ? null : (! $role['superuser'] && ! $role['bypass_rls']);
    }
}
