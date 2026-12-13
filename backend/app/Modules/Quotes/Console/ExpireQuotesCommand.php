<?php

declare(strict_types=1);

namespace App\Modules\Quotes\Console;

use App\Modules\Quotes\Services\QuoteService;
use App\Support\Console\UsesSystemConnection;
use Illuminate\Console\Command;

final class ExpireQuotesCommand extends Command
{
    use UsesSystemConnection;

    protected $signature = 'portak:quotes:expire';

    protected $description = 'Mark issued quotes whose validity has passed as expired (and their quoted requests). Idempotent.';

    public function handle(QuoteService $quotes): int
    {
        $this->useSystemConnection();
        $this->info('Expired quotes: '.$quotes->expireDue());

        return self::SUCCESS;
    }
}
