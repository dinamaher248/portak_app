<?php

declare(strict_types=1);

namespace App\Modules\Transport\Console;

use App\Modules\Transport\Services\TransportJobService;
use App\Support\Console\UsesSystemConnection;
use Illuminate\Console\Command;

/** Company accepted but missed the driver-assignment deadline: lapse the offer, send the job back to the office. */
final class ExpireAssignmentsCommand extends Command
{
    use UsesSystemConnection;

    protected $signature = 'portak:transport:expire';

    protected $description = 'Lapse transport offers whose driver-assignment deadline has passed. Idempotent.';

    public function handle(TransportJobService $jobs): int
    {
        $this->useSystemConnection();
        $this->info('Lapsed offers: '.$jobs->expire());

        return self::SUCCESS;
    }
}
