<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Wires cross-cutting module infrastructure: per-module migrations and the
 * default API rate limiter. Module routes are loaded from routes/api.php.
 */
class ModulesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        $migrationPaths = glob(app_path('Modules/*/Database/Migrations'), GLOB_ONLYDIR) ?: [];
        $this->loadMigrationsFrom($migrationPaths);
    }
}
