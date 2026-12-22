<?php

declare(strict_types=1);

namespace App\Modules\System\Services;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Step 10 (D10-05): records every scheduled `portak:*` run and logs failures at critical level (the alert hook). */
final class ScheduleHeartbeatListener
{
    public function starting(ScheduledTaskStarting $event): void
    {
        $this->write($event->task->command ?? '', ['last_started_at' => now()]);
    }

    public function finished(ScheduledTaskFinished $event): void
    {
        $task = $this->nameOf($event->task->command ?? '');
        if ($task === null) {
            return;
        }
        $runtimeMs = (int) round($event->runtime * 1000);
        if (($event->task->exitCode ?? 0) !== 0) {
            $this->failed($task, $runtimeMs, 'exit code '.$event->task->exitCode);

            return;
        }
        $this->upsert($task, ['last_succeeded_at' => now(), 'consecutive_failures' => 0, 'last_runtime_ms' => $runtimeMs]);
    }

    public function failedEvent(ScheduledTaskFailed $event): void
    {
        $task = $this->nameOf($event->task->command ?? '');
        if ($task !== null) {
            $this->failed($task, 0, $event->exception::class);
        }
    }

    private function failed(string $task, int $runtimeMs, string $reason): void
    {
        $this->upsert($task, ['last_failed_at' => now(), 'last_runtime_ms' => $runtimeMs], increment: true);
        Log::critical('scheduled task failed', ['alert' => 'scheduled_task_failed', 'task' => $task, 'reason' => $reason]);
    }

    private function nameOf(string $command): ?string
    {
        return preg_match('/\b(portak:[a-z0-9:_-]+)/', $command, $m) === 1 ? $m[1] : null;
    }

    /** @param array<string, mixed> $values */
    private function write(string $command, array $values): void
    {
        $task = $this->nameOf($command);
        if ($task !== null) {
            $this->upsert($task, $values);
        }
    }

    /** @param array<string, mixed> $values */
    private function upsert(string $task, array $values, bool $increment = false): void
    {
        try {
            $now = now();
            $updated = DB::table('scheduled_task_runs')->where('task', $task)->update($values + ['updated_at' => $now]);
            if ($updated === 0) {
                DB::table('scheduled_task_runs')->insertOrIgnore(['task' => $task, 'created_at' => $now, 'updated_at' => $now, 'consecutive_failures' => 0] + $values);
            }
            if ($increment) {
                DB::table('scheduled_task_runs')->where('task', $task)->increment('consecutive_failures');
            }
        } catch (Throwable $e) {
            // Monitoring must never break the job it watches.
            Log::warning('schedule heartbeat could not be written', ['exception' => $e::class]);
        }
    }
}
