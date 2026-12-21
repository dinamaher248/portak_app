<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\System\Console\HealthCheckCommand;
use App\Modules\System\Console\LegacyDryRunCommand;
use App\Modules\System\Console\PreflightCommand;
use App\Modules\System\Services\ScheduleHeartbeatListener;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Step 10: scheduler heartbeat + operations commands. */
final class ObservabilityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([HealthCheckCommand::class, PreflightCommand::class, LegacyDryRunCommand::class]);
        }
        Event::listen(ScheduledTaskStarting::class, [ScheduleHeartbeatListener::class, 'starting']);
        Event::listen(ScheduledTaskFinished::class, [ScheduleHeartbeatListener::class, 'finished']);
        Event::listen(ScheduledTaskFailed::class, [ScheduleHeartbeatListener::class, 'failedEvent']);
    }
}
