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
        $database = $this->checkDatabase();

        return $this->liveness() + [
            'status' => $database ? 'ok' : 'degraded',
            'checks' => ['database' => ['status' => $database ? 'ok' : 'error']],
        ];
    }

    private function checkDatabase(): bool
    {
        try {
            DB::connection()->select('select 1');

            return true;
        } catch (Throwable $e) {
            // Details go to the log only; the response never exposes DB internals.
            Log::error('Health check: database unreachable', ['exception' => $e::class]);

            return false;
        }
    }
}
