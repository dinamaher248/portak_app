<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Step 10 item 4: indexes found by measuring the heavy paths on a volume dataset (ops/perf-dataset.sql)
 * under the real runtime role.
 *
 *  - charges: the staff list is "newest first" (optionally by status) joined to shipments. Without an
 *    ordered index Postgres joined all 90k rows and sorted them (405 ms); with it, 50 rows (22 ms).
 *  - tenant columns used by the RLS OR-policies (organization_id = current_org OR customer_id = ...):
 *    the customer side already had leading indexes, the organisation side did not, so a partner-portal
 *    user's query on these tables was a sequential scan filtered row by row.
 *
 * IF NOT EXISTS keeps the migration safe on a database where an operator already added one by hand.
 */
return new class extends Migration
{
    /** @var array<string, string> index => definition */
    private const INDEXES = [
        'charges_created_at_id_index' => 'charges (created_at desc, id desc)',
        'charges_status_created_at_id_index' => 'charges (status, created_at desc, id desc)',
        'shipments_organization_id_created_at_index' => 'shipments (organization_id, created_at)',
        'shipment_requests_organization_id_created_at_index' => 'shipment_requests (organization_id, created_at)',
        'customer_quotes_organization_id_index' => 'customer_quotes (organization_id)',
        'clearance_cases_customer_organization_id_index' => 'clearance_cases (customer_organization_id)',
        'user_notifications_organization_id_index' => 'user_notifications (organization_id)',
        'bills_of_lading_organization_id_index' => 'bills_of_lading (organization_id)',
        'form_submissions_organization_id_index' => 'form_submissions (organization_id)',
        'trips_organization_id_index' => 'trips (organization_id)',
        'transport_drivers_organization_id_index' => 'transport_drivers (organization_id)',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $def) {
            DB::statement("create index if not exists {$name} on {$def}");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("drop index if exists {$name}");
        }
    }
};
