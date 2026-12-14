<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Step 07 (D7-21). The transport company holding an offer on a shipment's job, and the customs office assigned to its
| clearance case, change the shipment's stage through their module (driver accepts -> transport_assigned, office clears ->
| customs_released ...). Row-level security therefore lets them reach THAT shipment (and, through it, its services and
| history). No API of those modules returns a price. Likewise a clearance document and a delivery proof become readable
| to the parties of the record that holds them (the customer and the assigned office; the customer for a proof).
|
| TenantRls::custom() replaces all policies of a table, so the original tenant_isolation policy is restated here.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $owner = '('.TenantRls::orgExpr('organization_id').' OR '.TenantRls::userExpr('customer_id').' OR '.TenantRls::PLATFORM.')';
        $parties = '(EXISTS (SELECT 1 FROM transport_jobs j WHERE j.shipment_id = shipments.id) OR EXISTS (SELECT 1 FROM clearance_cases c WHERE c.shipment_id = shipments.id AND c.organization_id = '.TenantRls::CURRENT_ORG.'))';
        TenantRls::custom('shipments', [
            'tenant_isolation' => ['ALL', $owner, $owner],
            'module_parties' => ['ALL', $parties, $parties],
        ]);

        $fileOwner = '('.TenantRls::orgExpr('organization_id').' OR '.TenantRls::userExpr('owner_user_id').' OR '.TenantRls::PLATFORM.')';
        $linked = '(EXISTS (SELECT 1 FROM clearance_documents d WHERE d.file_id = stored_files.id) OR EXISTS (SELECT 1 FROM delivery_confirmations dc WHERE dc.proof_file_id = stored_files.id))';
        TenantRls::custom('stored_files', [
            'tenant_isolation' => ['ALL', $fileOwner, $fileOwner],
            'linked_read' => ['SELECT', $linked, null],
        ]);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        TenantRls::organizationOrUserOwned('shipments', 'organization_id', 'customer_id');
        TenantRls::organizationOrUserOwned('stored_files', 'organization_id', 'owner_user_id');
    }
};
