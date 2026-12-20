<?php

declare(strict_types=1);

namespace App\Modules\System\Services;

use App\Support\Database\DatabaseRoleInspector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HealthCheckService
{
    public function __construct(private readonly DatabaseRoleInspector $roles)
    {
    }

    /** @return array<string, mixed> */
    public function liveness(): array
    {
        return [
            'status' => 'ok',
            'service' => (string) config('app.name'),
            'version' => (string) config('portak.api_version'),
            'timestamp' => now()->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function readiness(): array
    {
        $databaseHealthy = $this->checkDatabase();
        $checks = ['database' => ['status' => $databaseHealthy ? 'ok' : 'error']];
        $roleHealthy = true;

        if ($databaseHealthy && $this->mustUseRestrictedRole()) {
            // RLS only protects when the runtime role is neither superuser nor BYPASSRLS (Step 03, D3-03).
            $roleHealthy = $this->roles->isSubjectToRls() !== false;
            $checks['database_role'] = ['status' => $roleHealthy ? 'ok' : 'error'];
            if (! $roleHealthy) {
                Log::error('Health check: the database role bypasses row-level security');
            }
        }

        // Step 10: the scheduler heartbeat is reported but never fails readiness (a stuck scheduler must not pull web servers out).
        try {
            $checks['scheduler'] = ['status' => $databaseHealthy ? app(ScheduleMonitor::class)->summary() : 'unknown'];
        } catch (Throwable) {
            $checks['scheduler'] = ['status' => 'unknown'];
        }

        // array_merge(), NOT the `+` union operator: liveness() already contains 'status' => 'ok',
        // and with `+` the LEFT operand wins, so a failed check silently kept the top-level
        // status at 'ok' and the controller answered 200 instead of 503.
        return array_merge($this->liveness(), [
            'status' => ($databaseHealthy && $roleHealthy) ? 'ok' : 'degraded',
            'checks' => $checks,
        ]);
    }

    private function checkDatabase(): bool
    {
        try {
            DB::connection()->select('select 1');

            return true;
        } catch (Throwable $e) {
            // Any failure counts as an unhealthy dependency: a connection name that is not
            // configured (InvalidArgumentException), a refused/unreachable server, bad credentials
            // or a query error. Only the exception class is logged; the message may contain host
            // or credential details, so it is never logged or returned in the response.
            Log::error('Health check: database unreachable', ['exception' => $e::class]);

            return false;
        }
    }

    public function mustUseRestrictedRole(): bool
    {
        $configured = config('portak_database.require_restricted_role');

        return $configured === null ? ! app()->environment(['local', 'testing']) : filter_var($configured, FILTER_VALIDATE_BOOLEAN);
    }
}
