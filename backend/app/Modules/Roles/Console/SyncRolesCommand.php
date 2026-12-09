<?php

declare(strict_types=1);

namespace App\Modules\Roles\Console;

use App\Modules\Roles\Services\RoleCatalogSynchronizer;
use App\Support\Console\UsesSystemConnection;
use Illuminate\Console\Command;

final class SyncRolesCommand extends Command
{
    use UsesSystemConnection;

    protected $signature = 'portak:sync-roles';

    protected $description = 'Synchronise system roles and permissions with config/portak_authorization.php (idempotent).';

    public function handle(RoleCatalogSynchronizer $synchronizer): int
    {
        $this->useSystemConnection();
        $synchronizer->sync();
        $this->info('Roles and permissions synchronised.');

        return self::SUCCESS;
    }
}
