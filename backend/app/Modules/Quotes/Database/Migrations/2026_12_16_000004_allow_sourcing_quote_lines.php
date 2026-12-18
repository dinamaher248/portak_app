<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* Step 09 (D9-08): a customer quote line may now come from an adopted China Partner quotation (`sourcing`). */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('ALTER TABLE customer_quote_lines DROP CONSTRAINT IF EXISTS cql_source_check');
        DB::statement("ALTER TABLE customer_quote_lines ADD CONSTRAINT cql_source_check CHECK (source IN ('fee_rule','manual','sourcing'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::table('customer_quote_lines')->where('source', 'sourcing')->update(['source' => 'manual']);
        DB::statement('ALTER TABLE customer_quote_lines DROP CONSTRAINT IF EXISTS cql_source_check');
        DB::statement("ALTER TABLE customer_quote_lines ADD CONSTRAINT cql_source_check CHECK (source IN ('fee_rule','manual'))");
    }
};
