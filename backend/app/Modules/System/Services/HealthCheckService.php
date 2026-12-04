<?php

declare(strict_types=1);

namespace App\Modules\System\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HealthCheckService
{
    /** @return array<string, mixed> */
    public function liveness(): array
    {
        return [
            'status' => 'ok',
            'service' => (string) config('app.name'),
            'environment' => app()->environment(),
            'version' => (string) config('portak.api_version'),
            'timestamp' => now()->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function readiness(): array
    {
        $databaseHealthy = $this->checkDatabase();

        // array_merge(), NOT the `+` union operator: liveness() already contains 'status' => 'ok',
        // and with `+` the LEFT operand wins, so a failed check silently kept the top-level
        // status at 'ok' and the controller answered 200 instead of 503.
        return array_merge($this->liveness(), [
            'status' => $databaseHealthy ? 'ok' : 'degraded',
            'checks' => ['database' => ['status' => $databaseHealthy ? 'ok' : 'error']],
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
}
