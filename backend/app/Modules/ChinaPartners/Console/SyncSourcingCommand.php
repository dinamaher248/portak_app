<?php

declare(strict_types=1);

namespace App\Modules\ChinaPartners\Console;

use App\Modules\ChinaPartners\Services\SourcingService;
use App\Support\Console\UsesSystemConnection;
use Illuminate\Console\Command;

final class SyncSourcingCommand extends Command
{
    use UsesSystemConnection;

    protected $signature = 'portak:sourcing:sync';

    protected $description = 'Close the active China Partner assignment of every request that ended (cancelled, rejected, expired, accepted). Idempotent.';

    public function handle(SourcingService $sourcing): int
    {
        $this->useSystemConnection();
        $this->info('Closed assignments: '.$sourcing->closeEnded());

        return self::SUCCESS;
    }
}
