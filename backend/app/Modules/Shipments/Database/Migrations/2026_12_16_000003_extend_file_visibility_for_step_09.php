<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Step 09 (D9-05, D9-16). Two more parties may READ a stored file (never write): the China Partner holding an ACTIVE
| assignment reads the customer's specification files of that sourcing request, and the customs office assigned to a shipment's
| clearance case reads the shipment's Bill of Lading file. TenantRls::custom() replaces all policies of a table, so the
| earlier ones are restated.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $fileOwner = '('.TenantRls::orgExpr('organization_id').' OR '.TenantRls::userExpr('owner_user_id').' OR '.TenantRls::PLATFORM.')';
        $linked = '(EXISTS (SELECT 1 FROM clearance_documents d WHERE d.file_id = stored_files.id) OR EXISTS (SELECT 1 FROM delivery_confirmations dc WHERE dc.proof_file_id = stored_files.id)'
            .' OR EXISTS (SELECT 1 FROM sourcing_spec_files f JOIN sourcing_assignments a ON a.sourcing_request_id = f.sourcing_request_id'
            ." WHERE f.file_id = stored_files.id AND a.partner_organization_id = ".TenantRls::CURRENT_ORG." AND a.status IN ('offered','accepted','quoted'))"
            .' OR EXISTS (SELECT 1 FROM bills_of_lading b JOIN shipments s ON s.request_id = b.request_id JOIN clearance_cases c ON c.shipment_id = s.id'
            .' WHERE b.file_id = stored_files.id AND c.organization_id = '.TenantRls::CURRENT_ORG.'))';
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

        $fileOwner = '('.TenantRls::orgExpr('organization_id').' OR '.TenantRls::userExpr('owner_user_id').' OR '.TenantRls::PLATFORM.')';
        $linked = '(EXISTS (SELECT 1 FROM clearance_documents d WHERE d.file_id = stored_files.id) OR EXISTS (SELECT 1 FROM delivery_confirmations dc WHERE dc.proof_file_id = stored_files.id))';
        TenantRls::custom('stored_files', [
            'tenant_isolation' => ['ALL', $fileOwner, $fileOwner],
            'linked_read' => ['SELECT', $linked, null],
        ]);
    }
};
