<?php

declare(strict_types=1);

namespace App\Modules\Wallet\Console;

use App\Modules\Wallet\Services\DeductionService;
use App\Support\Console\UsesSystemConnection;
use Illuminate\Console\Command;

final class ExpireDeductionsCommand extends Command
{
    use UsesSystemConnection;

    protected $signature = 'portak:wallet:expire';

    protected $description = 'Mark pending wallet deduction requests past their expiry as expired. Idempotent (approval also checks expiry itself).';

    public function handle(DeductionService $deductions): int
    {
        $this->useSystemConnection();
        $this->info('Expired deduction requests: '.$deductions->expireDue());

        return self::SUCCESS;
    }
}
