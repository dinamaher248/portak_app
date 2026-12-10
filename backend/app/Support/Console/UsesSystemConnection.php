<?php

declare(strict_types=1);

namespace App\Support\Console;

use Illuminate\Support\Facades\DB;

/**
 * Console commands that must see every tenant's rows (bootstrap, catalogue sync) run on the privileged `system`
 * connection (portak_owner, BYPASSRLS) when it differs from the runtime connection. With a single-role setup (same
 * credentials) nothing changes, which also keeps in-process tests on their own transaction-wrapped connection.
 */
trait UsesSystemConnection
{
    protected function useSystemConnection(): void
    {
        $default = (array) config('database.connections.'.config('database.default'));
        $system = (array) config('database.connections.system');

        if (($default['driver'] ?? null) !== 'pgsql' || $system === []) {
            return;
        }

        foreach (['url', 'host', 'port', 'database', 'username', 'password'] as $key) {
            if (($default[$key] ?? null) !== ($system[$key] ?? null)) {
                DB::setDefaultConnection('system');

                return;
            }
        }
    }
}
