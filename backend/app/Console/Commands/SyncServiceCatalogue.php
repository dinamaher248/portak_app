<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Services\Services\CatalogueSeeder;
use Illuminate\Console\Command;

class SyncServiceCatalogue extends Command
{
    protected $signature = 'portak:catalogue:sync {country=SD : ISO 3166-1 alpha-2 code of an existing country}';

    protected $description = 'Create any missing PROPOSED catalogue services and draft forms for a country (never changes existing rows)';

    public function handle(CatalogueSeeder $seeder): int
    {
        $created = $seeder->sync((string) $this->argument('country'));
        $this->info("Created {$created['services']} service(s) and {$created['forms']} draft form(s).");

        return self::SUCCESS;
    }
}
