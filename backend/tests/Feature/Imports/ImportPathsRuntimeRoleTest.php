<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsShipments;
use Tests\Support\InteractsWithRuntimeRole;
use Tests\Support\RunsImportPaths;
use Tests\Support\RunsLogisticsJourney;

/** Step 09 / D3-07: both new paths while the connection is the restricted runtime role (row-level security really enforced). */
final class ImportPathsRuntimeRoleTest extends AuthzTestCase
{
    use BuildsShipments;
    use InteractsWithRuntimeRole;
    use RunsImportPaths;
    use RunsLogisticsJourney;

    private function prepare(): array
    {
        $this->requirePostgres();
        $this->liveImportCatalogue();
        Storage::fake('portak_files');
        config(['portak_files.disk' => 'portak_files']);
        $p = $this->importParties();
        $customer = $this->customer();
        $stranger = $this->customer();
        $ops = $this->staff([], 'operations');
        $this->bindFakeVerifier();
        $this->useRuntimeRole();

        return [$p, $this->loginAs($customer, 'customer_app'), $this->loginAs($ops, 'staff_dashboard'), $this->loginAs($stranger, 'customer_app')];
    }

    public function test_path_1_works_under_row_level_security_and_hides_the_customer_and_the_price(): void
    {
        [$p, $c, $s, $x] = $this->prepare();
        $this->path1Journey($p, $c, $s, $x);

        // The partner organisation reaches ONLY its tables: no request, no customer price, no other partner's rows.
        $partnerUser = ['app.current_user' => (string) $p['partnerUser']->id, 'app.current_org' => (string) $p['partner']->id, 'app.audience' => 'china_partner_portal'];
        $this->assertSame(0, $this->withRls($partnerUser, fn () => DB::table('shipment_requests')->count()));
        $this->assertSame(0, $this->withRls($partnerUser, fn () => DB::table('shipments')->count()));
        $this->assertSame(0, $this->withRls($partnerUser, fn () => DB::table('sourcing_adoptions')->count()));
        $this->assertSame(0, $this->withRls($partnerUser, fn () => DB::table('customer_quotes')->count()));
        $this->assertSame(1, $this->withRls($partnerUser, fn () => DB::table('sourcing_requests')->count()));
        $other = ['app.current_user' => (string) $p['otherPartnerUser']->id, 'app.current_org' => (string) $p['otherPartner']->id, 'app.audience' => 'china_partner_portal'];
        foreach (['sourcing_requests', 'sourcing_assignments', 'sourcing_quotations', 'sourcing_quotation_items', 'sourcing_clarifications', 'sourcing_spec_files'] as $table) {
            $this->assertSame(0, $this->withRls($other, fn () => DB::table($table)->count()), $table);
        }
        // The customer has no policy on sourcing at all.
        $customer = ['app.current_user' => (string) DB::table('shipment_requests')->value('customer_id'), 'app.audience' => 'customer_app'];
        foreach (['sourcing_requests', 'sourcing_assignments', 'sourcing_quotations', 'sourcing_adoptions'] as $table) {
            $this->assertSame(0, $this->withRls($customer, fn () => DB::table($table)->count()), $table);
        }
    }

    public function test_path_2_works_under_row_level_security_and_the_other_office_sees_nothing(): void
    {
        [$p, $c, $s, $x] = $this->prepare();
        $this->path2Journey($p, $c, $s, $x);

        foreach ([['bills_of_lading', 'request_id'], ['shipment_tracking_events', 'shipment_id']] as [$table]) {
            $other = ['app.current_user' => (string) $p['otherBroker']->id, 'app.current_org' => (string) $p['otherOffice']->id, 'app.audience' => 'broker_app'];
            $this->assertSame(0, $this->withRls($other, fn () => DB::table($table)->count()), $table);
            $company = ['app.current_user' => (string) $p['owner']->id, 'app.current_org' => (string) $p['company']->id, 'app.audience' => 'transport_portal'];
            $this->assertSame(0, $this->withRls($company, fn () => DB::table($table)->count()), $table);
            $partner = ['app.current_user' => (string) $p['partnerUser']->id, 'app.current_org' => (string) $p['partner']->id, 'app.audience' => 'china_partner_portal'];
            $this->assertSame(0, $this->withRls($partner, fn () => DB::table($table)->count()), $table);
        }
        $office = ['app.current_user' => (string) $p['broker']->id, 'app.current_org' => (string) $p['office']->id, 'app.audience' => 'broker_app'];
        $this->assertGreaterThan(0, $this->withRls($office, fn () => DB::table('shipment_tracking_events')->count()));
        $this->assertGreaterThan(0, $this->withRls($office, fn () => DB::table('bills_of_lading')->count()));
        // Nobody but platform staff writes tracking events.
        $this->assertDatabaseRefuses(fn () => $this->withRls($office, fn () => DB::table('shipment_tracking_events')->insert([
            'shipment_id' => DB::table('shipments')->value('id'), 'type' => 'other', 'occurred_at' => now(), 'source' => 'manual', 'created_at' => now(),
        ])));
    }
}
