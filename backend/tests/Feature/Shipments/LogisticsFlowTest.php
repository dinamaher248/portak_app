<?php

declare(strict_types=1);

namespace Tests\Feature\Shipments;

use App\Modules\Transport\Services\TransportJobService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsShipments;
use Tests\Support\RunsLogisticsJourney;

/** Step 07: customs clearance + inland transport through the real HTTP API, quote to delivery. */
final class LogisticsFlowTest extends AuthzTestCase
{
    use BuildsShipments;
    use RunsLogisticsJourney;

    protected function setUp(): void
    {
        parent::setUp();
        $this->liveCatalogue();
    }

    public function test_the_whole_journey_from_quote_to_delivery(): void
    {
        $p = $this->logisticsParties();
        $this->journey($p, $this->customerToken(), $this->staffToken(), $this->customerToken());
    }

    public function test_a_missed_assignment_deadline_returns_the_job_to_the_office_queue(): void
    {
        $p = $this->logisticsParties();
        $c = $this->customerToken();
        $s = $this->staffToken();
        $owner = $this->loginAs($p['owner'], 'transport_portal');
        $q = $this->issuedQuote($c, $s, ['inland_transport']);
        $ship = (string) $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->assertOk()->json('data.shipment.id');
        foreach (['in_warehouse'] as $to) {
            $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/advance", ['to' => $to])->assertOk();
        }
        $job = (string) DB::table('transport_jobs')->where('shipment_id', $ship)->value('id');

        $this->assertSame(['driver_assignment_minutes' => 30], $this->getAs($s, '/api/v1/admin/transport/settings')->json('data'));
        $this->sendAs($s, 'PUT', '/api/v1/admin/transport/settings', ['driver_assignment_minutes' => 0])->assertStatus(422);
        $this->sendAs($this->staffToken('operations'), 'PUT', '/api/v1/admin/transport/settings', ['driver_assignment_minutes' => 5])->assertStatus(403); // admin only
        $this->sendAs($s, 'PUT', '/api/v1/admin/transport/settings', ['driver_assignment_minutes' => 5])->assertOk()->assertJsonPath('data.driver_assignment_minutes', 5);

        $this->sendAs($s, 'POST', "/api/v1/admin/transport/jobs/{$job}/offer", ['organization_id' => $p['company']->id])->assertOk();
        $this->sendAs($owner, 'POST', "/api/v1/transport/jobs/{$job}/accept")->assertOk();
        $this->assertEqualsWithDelta(5 * 60, now()->diffInSeconds(DB::table('transport_jobs')->where('id', $job)->value('driver_assignment_deadline_at'), false), 5);

        $this->artisan('portak:transport:expire')->assertExitCode(0);
        $this->assertSame('awaiting_driver_assignment', DB::table('transport_jobs')->where('id', $job)->value('status')); // not yet due

        $this->travel(6)->minutes();
        $this->assertSame(1, app(TransportJobService::class)->expire());
        $this->assertSame(0, app(TransportJobService::class)->expire()); // idempotent
        $this->assertSame('reassignment_required', DB::table('transport_jobs')->where('id', $job)->value('status'));
        $this->assertSame('lapsed', DB::table('transport_job_offers')->where('job_id', $job)->value('status'));
        $this->sendAs($owner, 'POST', "/api/v1/transport/jobs/{$job}/assign", ['driver_id' => 1, 'vehicle_id' => 1])->assertStatus(404);
        $this->sendAs($s, 'POST', "/api/v1/admin/transport/jobs/{$job}/offer", ['organization_id' => $p['company']->id])->assertStatus(409)->assertJsonPath('code', 'company_already_tried');
        $this->sendAs($s, 'POST', "/api/v1/admin/transport/jobs/{$job}/offer", ['organization_id' => $p['otherCompany']->id])->assertOk();
    }

    public function test_a_shipment_without_inland_transport_gets_no_job_and_without_clearance_no_case(): void
    {
        $c = $this->customerToken();
        $s = $this->staffToken();
        $q = $this->issuedQuote($c, $s, ['sea_freight']);
        $ship = (string) $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->json('data.shipment.id');
        foreach (['international_transit', 'arrived', 'in_warehouse'] as $to) {
            $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/advance", ['to' => $to])->assertOk();
        }
        $this->assertSame(0, DB::table('transport_jobs')->count());
        $this->assertSame(0, DB::table('clearance_cases')->count());
        $this->getAs($c, "/api/v1/customer/shipments/{$ship}/clearance")->assertStatus(404);
    }
}
