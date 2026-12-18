<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Quotes\Console\ExpireQuotesCommand;
use App\Modules\Quotes\Services\FeeRuleLineSource;
use App\Modules\Quotes\Services\QuoteService;
use App\Modules\Shipments\Services\Intake\AlreadyPurchasedIntake;
use App\Modules\Shipments\Services\Intake\AlreadyShippedIntake;
use App\Modules\Shipments\Services\Intake\IntakeRegistry;
use App\Modules\Shipments\Services\Intake\NewImporterIntake;
use App\Modules\Shipments\Events\ShipmentStageChanged;
use App\Modules\Transport\Console\ExpireAssignmentsCommand;
use App\Modules\Wallet\Console\ExpireDeductionsCommand;
use App\Modules\Wallet\Console\ReconcileWalletsCommand;
use App\Modules\Transport\Listeners\CreateTransportJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Step 06/07 wiring: intake strategies, quote line sources, expiry commands and schedules, the transport-job listener. */
final class ShipmentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(IntakeRegistry::class, fn ($app): IntakeRegistry => new IntakeRegistry([
            new NewImporterIntake(), new AlreadyShippedIntake(), new AlreadyPurchasedIntake(),
        ]));
        $this->app->singleton(QuoteService::class, fn ($app): QuoteService => new QuoteService(
            [$app->make(FeeRuleLineSource::class), $app->make(\App\Modules\Quotes\Services\SourcingLineSource::class)],
            $app->make(\App\Modules\Shipments\Services\ShipmentConvergenceService::class),
            $app->make(\App\Modules\Notifications\Services\NotificationDispatcher::class),
            $app->make(\App\Support\Audit\AuditRecorder::class),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ExpireQuotesCommand::class, ExpireAssignmentsCommand::class, ExpireDeductionsCommand::class, ReconcileWalletsCommand::class, \App\Modules\ChinaPartners\Console\SyncSourcingCommand::class]);
        }
        Event::listen(ShipmentStageChanged::class, CreateTransportJob::class);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('portak:quotes:expire')->everyFifteenMinutes()->withoutOverlapping();
            $schedule->command('portak:transport:expire')->everyMinute()->withoutOverlapping();
            $schedule->command('portak:sourcing:sync')->hourly()->withoutOverlapping();
            $schedule->command('portak:wallet:expire')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('portak:wallet:reconcile')->dailyAt('03:00')->withoutOverlapping();
        });
    }
}
