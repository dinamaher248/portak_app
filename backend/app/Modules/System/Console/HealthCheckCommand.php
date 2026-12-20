<?php

declare(strict_types=1);

namespace App\Modules\System\Console;

use App\Modules\System\Services\ScheduleMonitor;
use App\Support\Database\DatabaseRoleInspector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Step 10: one command for an external monitor (cron monitor, Nagios-style probe, container healthcheck).
 * Exit 0 = healthy, 1 = a problem. `--json` prints a machine-readable report. Read-only.
 */
final class HealthCheckCommand extends Command
{
    protected $signature = 'portak:health:check {--json : Print the report as JSON}';

    protected $description = 'Database, runtime role, scheduler heartbeat and queue backlog in one pass (exit 1 on any problem).';

    public function handle(ScheduleMonitor $schedule, DatabaseRoleInspector $roles, \App\Modules\System\Services\HealthCheckService $health): int
    {
        $checks = [];
        try {
            DB::select('select 1');
            $checks['database'] = ['status' => 'ok'];
        } catch (Throwable $e) {
            $checks['database'] = ['status' => 'error', 'detail' => $e::class];
            return $this->finish($checks);
        }

        $restricted = $roles->isSubjectToRls();
        $checks['database_role'] = ['status' => ($restricted === false && $health->mustUseRestrictedRole()) ? 'error' : 'ok', 'detail' => $restricted === null ? 'not postgres' : ($restricted ? 'subject to RLS' : 'BYPASSES RLS')];

        $tasks = $schedule->report();
        $bad = array_values(array_filter($tasks, fn (array $t): bool => ! in_array($t['status'], ['ok', 'starting'], true)));
        $checks['scheduler'] = ['status' => $bad === [] ? 'ok' : 'error', 'tasks' => $tasks];

        $failed = (int) DB::table('failed_jobs')->count();
        $oldest = DB::table('jobs')->min('available_at');
        $lagMinutes = $oldest === null ? 0 : (int) max(0, (time() - (int) $oldest) / 60);
        $checks['queue'] = ['status' => ($failed > 0 || $lagMinutes > 15) ? 'error' : 'ok', 'failed_jobs' => $failed, 'oldest_pending_minutes' => $lagMinutes];

        return $this->finish($checks);
    }

    /** @param array<string, array<string, mixed>> $checks */
    private function finish(array $checks): int
    {
        $problem = array_filter($checks, fn (array $c): bool => $c['status'] !== 'ok') !== [];
        if ($this->option('json')) {
            $this->line((string) json_encode(['status' => $problem ? 'error' : 'ok', 'checks' => $checks], JSON_UNESCAPED_SLASHES));
        } else {
            foreach ($checks as $name => $c) {
                $this->line(sprintf('%-14s %s%s', $name, strtoupper((string) $c['status']), isset($c['detail']) ? '  ('.$c['detail'].')' : ''));
                foreach ((array) ($c['tasks'] ?? []) as $t) {
                    $this->line(sprintf('  %-26s %-9s last ok: %s', $t['task'], $t['status'], $t['last_succeeded_at'] ?? 'never'));
                }
            }
        }

        return $problem ? self::FAILURE : self::SUCCESS;
    }
}
