<?php

use App\Modules\Roles\Services\RoleCatalogSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Seeds the system roles/permissions so a freshly migrated database is usable. Idempotent. */
    public function up(): void
    {
        app(RoleCatalogSynchronizer::class)->sync();
    }

    public function down(): void
    {
        DB::table('permission_role')->delete();
        DB::table('permissions')->delete();
        DB::table('roles')->delete();
    }
};
