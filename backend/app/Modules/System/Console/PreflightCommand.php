<?php

declare(strict_types=1);

namespace App\Modules\System\Console;

use App\Support\Database\DatabaseRoleInspector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Step 10 (D10-07): refuses a production-shaped environment that is configured like a laptop. Run it in the deploy pipeline
 * BEFORE traffic: `php artisan portak:preflight` (exit 1 on any ERROR). `--as-production` evaluates the rules even on a dev machine.
 * Read-only; prints names and verdicts, never secret values.
 */
final class PreflightCommand extends Command
{
    protected $signature = 'portak:preflight {--as-production : Judge as if APP_ENV=production}';

    protected $description = 'Deployment gate: debug off, no test OTP, real OTP sender, staff second factor on, restricted DB role, migrations applied.';

    public function handle(DatabaseRoleInspector $roles): int
    {
        $production = $this->option('as-production') || app()->environment('production');
        $results = [];
        $add = function (string $level, string $name, bool $pass, string $hint) use (&$results, $production): void {
            $results[] = [$pass ? 'ok' : ($production ? $level : 'warn'), $name, $pass ? '' : $hint];
        };

        $add('ERROR', 'APP_DEBUG is false', config('app.debug') === false, 'Set APP_DEBUG=false: debug pages leak configuration.');
        $add('ERROR', 'APP_KEY is set', (string) config('app.key') !== '', 'php artisan key:generate');
        $add('ERROR', 'No OTP test phones configured', ! \App\Modules\Auth\Services\OtpCodeGenerator::testSettingsConfigured(), 'Remove PORTAK_OTP_TEST_PHONES / PORTAK_OTP_TEST_CODE.');
        $add('ERROR', 'Staff second factor is required', config('portak_auth.second_factor.staff_mode') === 'required', 'PORTAK_STAFF_SECOND_FACTOR must be "required".');
        $add('ERROR', 'A real OTP sender is configured', (string) config('portak_auth.otp.sender') !== 'null', 'PORTAK_OTP_SENDER=null drops every code: nobody can sign in (O38).');
        $add('ERROR', 'CORS has an explicit origin list', ! in_array('*', (array) config('cors.allowed_origins'), true) && (array) config('cors.allowed_origins') !== [], 'Set CORS_ALLOWED_ORIGINS to the portal origins (no *).');
        $add('ERROR', 'Access tokens expire', (int) config('portak_auth.token.ttl_minutes') > 0, 'PORTAK_TOKEN_TTL_MINUTES must be positive.');
        $add('WARN', 'OTP guess lockout is on', (int) config('portak_auth.otp.lockout_failures') > 0, 'PORTAK_OTP_LOCKOUT_FAILURES=0 disables the lockout.');
        $add('ERROR', 'Private file disk is not public', ! in_array((string) config('portak_files.disk'), ['public', 'local_public'], true), 'Files must live on a private disk.');
        $add('WARN', 'Queue is not "sync"', config('queue.default') !== 'sync', 'QUEUE_CONNECTION=sync runs jobs inside requests.');
        $add('ERROR', 'Cache is not "array"', config('cache.default') !== 'array', 'The array cache forgets throttles and idempotency state between requests.');
        $add('WARN', 'Logs are structured or rotated', ! in_array('single', explode(',', (string) env('LOG_STACK', 'single')), true) || config('logging.default') !== 'stack', 'Use LOG_STACK=json (stderr) or daily.');

        try {
            $restricted = $roles->isSubjectToRls();
            $add('ERROR', 'Runtime DB role is subject to row-level security', $restricted !== false, 'Connect as portak_app (database/provisioning/postgres-roles.sql), not a superuser/BYPASSRLS role.');
            $jit = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? (string) (\Illuminate\Support\Facades\DB::selectOne('show jit')->jit ?? 'off') : 'off';
            $add('WARN', 'Postgres JIT is off for the runtime role', $jit === 'off', 'RLS sub-selects trigger ~0.5 s JIT compiles: re-run postgres-roles.sql (ALTER ROLE portak_app SET jit = off).');
            $pending = $this->pendingMigrations();
            $add('ERROR', 'No pending migrations', $pending === 0, "{$pending} migration(s) not applied: php artisan migrate.");
        } catch (Throwable $e) {
            $add('ERROR', 'Database reachable', false, $e::class);
        }

        foreach ($results as [$level, $name, $hint]) {
            $this->line(sprintf('%-6s %s%s', strtoupper($level), $name, $hint !== '' ? "  -> {$hint}" : ''));
        }
        $errors = count(array_filter($results, fn (array $r): bool => $r[0] === 'ERROR'));
        $this->line($errors === 0 ? 'Preflight passed.' : "Preflight FAILED: {$errors} error(s).");

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function pendingMigrations(): int
    {
        $migrator = app('migrator');
        $files = $migrator->getMigrationFiles($migrator->paths() ?: [database_path('migrations')]);
        $ran = DB::table('migrations')->pluck('migration')->all();

        return count(array_diff(array_keys($files), $ran));
    }
}
