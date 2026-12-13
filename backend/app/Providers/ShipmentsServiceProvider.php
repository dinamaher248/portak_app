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
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/** Step 06 wiring: the intake strategies, the quote line sources, the expiry command and its schedule. */
final class ShipmentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(IntakeRegistry::class, fn ($app): IntakeRegistry => new IntakeRegistry([
            new NewImporterIntake(), new AlreadyShippedIntake(), new AlreadyPurchasedIntake(),
        ]));
        $this->app->singleton(QuoteService::class, fn ($app): QuoteService => new QuoteService(
            [$app->make(FeeRuleLineSource::class)],
            $app->make(\App\Modules\Shipments\Services\ShipmentConvergenceService::class),
            $app->make(\App\Modules\Notifications\Services\NotificationDispatcher::class),
            $app->make(\App\Support\Audit\AuditRecorder::class),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ExpireQuotesCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('portak:quotes:expire')->everyFifteenMinutes()->withoutOverlapping());
    }
}
