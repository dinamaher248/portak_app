<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Console\SyncRolesCommand;
use App\Modules\Users\Console\BootstrapSuperAdminCommand;
use App\Modules\Users\Console\SeedLocalDemoCommand;
use App\Support\Audit\AuditRecorder;
use App\Support\Audit\DbAuditRecorder;
use App\Support\Database\RlsSession;
use Illuminate\Support\ServiceProvider;

/** Step 02B wiring: acting-context holder (one per container), audit hook, console commands. */
class AuthorizationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ActingContextHolder::class);
        $this->app->singleton(RlsSession::class);
        $this->app->singleton(AuditRecorder::class, DbAuditRecorder::class);
        $this->app->bind(\App\Modules\Storage\Contracts\FileScanner::class, \App\Modules\Storage\Services\NullFileScanner::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SyncRolesCommand::class, BootstrapSuperAdminCommand::class, SeedLocalDemoCommand::class]);
        }
    }
}
