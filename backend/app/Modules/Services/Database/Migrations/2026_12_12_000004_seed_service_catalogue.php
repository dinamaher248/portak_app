<?php

use App\Modules\Services\Services\CatalogueSeeder;
use Illuminate\Database\Migrations\Migration;

/*
| Step 05: the PROPOSED Sudan catalogue as inactive services with unpublished draft forms (see CatalogueSeeder).
| `php artisan portak:catalogue:sync` runs the same idempotent seeder again (for example for a new country).
| Down does not delete: staff may already have published and bound forms, and published versions are immutable.
*/
return new class extends Migration
{
    public function up(): void
    {
        app(CatalogueSeeder::class)->sync('SD');
    }

    public function down(): void
    {
    }
};
