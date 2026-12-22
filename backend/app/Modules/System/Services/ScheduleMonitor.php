<?php

declare(strict_types=1);

namespace App\Modules\System\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Step 10 (D10-05): judges every configured scheduled command from the scheduler heartbeat.
 *
 * Statuses: ok | starting (never succeeded yet but still inside its own max age since monitoring began) |
 *           never_run (alert) | stale (last success older than its max age) | failing (the last run(s) failed).
 */
final class ScheduleMonitor
{
    /** @return list<array{task: string, status: string, last_succeeded_at: ?string, consecutive_failures: int, max_age_minutes: int}> */
    public function report(): array
    {
        $rows = DB::table('scheduled_task_runs')->get()->keyBy('task');
        $reference = $this->monitoringStartedAt($rows->min('created_at'));
        $out = [];

        foreach ((array) config('portak_observability.schedule', []) as $task => $maxAge) {
            $row = $rows->get($task);
            $failures = (int) ($row->consecutive_failures ?? 0);
            $lastOk = $row?->last_succeeded_at !== null ? Carbon::parse($row->last_succeeded_at) : null;

            if ($lastOk === null) {
                $status = $reference->diffInMinutes(now(), true) > $maxAge ? 'never_run' : 'starting';
            } elseif ($lastOk->diffInMinutes(now(), true) > $maxAge) {
                $status = 'stale';
            } else {
                $status = $failures > 0 ? 'failing' : 'ok';
            }

            $out[] = ['task' => $task, 'status' => $status, 'last_succeeded_at' => $lastOk?->toIso8601String(), 'consecutive_failures' => $failures, 'max_age_minutes' => (int) $maxAge];
        }

        return $out;
    }

    /** 'ok' or 'warn'. A warning never makes readiness fail: a stuck scheduler must not pull web servers out of rotation. */
    public function summary(): string
    {
        foreach ($this->report() as $r) {
            if (! in_array($r['status'], ['ok', 'starting'], true)) {
                return 'warn';
            }
        }

        return 'ok';
    }

    /** The earliest heartbeat row, or (before any run) the first moment anybody asked, remembered in the cache. */
    private function monitoringStartedAt(mixed $earliestRow): Carbon
    {
        if ($earliestRow !== null) {
            return Carbon::parse($earliestRow);
        }
        Cache::add('portak.schedule.monitoring_started_at', now()->timestamp, now()->addDays(30));

        return Carbon::createFromTimestamp((int) Cache::get('portak.schedule.monitoring_started_at', now()->timestamp));
    }
}
