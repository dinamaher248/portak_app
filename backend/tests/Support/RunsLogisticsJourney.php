<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Step 07 fixtures + the whole journey (quote -> clearance -> warehouse -> transport -> delivery) through the HTTP API.
 * Used twice: with the default (owner) connection and with the restricted runtime role.
 */
trait RunsLogisticsJourney
{
    private const PNG64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** @return array<string, mixed> parties created BEFORE the connection may be switched to the runtime role */
    protected function logisticsParties(): array
    {
        Storage::fake('portak_files');
        config(['portak_files.disk' => 'portak_files']);

        $office = $this->organization('customs_office', 'active', 'Port Office');
        $broker = $this->grant(User::factory()->create(), 'customs_broker', $office);
        $company = $this->organization('transport_company', 'active', 'Fast Trucks');
        $owner = $this->grant(User::factory()->create(), 'transport_owner', $company);
        $driverUser = $this->grant(User::factory()->create(), 'driver', $company);
        $otherCompany = $this->organization('transport_company', 'active', 'Other Trucks');
        $otherOwner = $this->grant(User::factory()->create(), 'transport_owner', $otherCompany);
        DB::table('customs_licences')->insert([
            'organization_id' => $office->id, 'holder_user_id' => $broker->id, 'licence_no' => 'SD-1', 'issuing_authority' => 'SCA', 'country_code' => 'SD',
            'valid_from' => now()->subDay()->toDateString(), 'valid_to' => now()->addYear()->toDateString(), 'status' => 'active', 'source' => 'own',
            'created_by' => $broker->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return compact('office', 'broker', 'company', 'owner', 'driverUser', 'otherCompany', 'otherOwner');
    }

    protected function uploadPng(string $token, string $purpose): string
    {
        $path = tempnam(sys_get_temp_dir(), 'portak');
        file_put_contents($path, base64_decode(self::PNG64));
        $this->app['auth']->forgetGuards();

        return (string) $this->post('/api/v1/files', ['purpose' => $purpose, 'file' => new UploadedFile($path, 'doc.png', null, null, true)], ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])
            ->assertStatus(201)->json('data.id');
    }

    /** @param array<string, mixed> $p */
    protected function journey(array $p, string $c, string $s, string $stranger, ?callable $afterDelivery = null): void
    {
        $broker = $this->loginAs($p['broker'], 'broker_app');
        $owner = $this->loginAs($p['owner'], 'transport_portal');
        $otherOwner = $this->loginAs($p['otherOwner'], 'transport_portal');
        $driver = $this->loginAs($p['driverUser'], 'driver_app');

        $q = $this->issuedQuote($c, $s, ['sea_freight', 'customs_clearance', 'inland_transport']);
        $ship = (string) $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->assertOk()->json('data.shipment.id');
        $go = fn (string $to) => $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/advance", ['to' => $to]);
        $go('international_transit')->assertOk();
        $go('arrived')->assertOk();

        // ---- clearance: the case exists from acceptance and starts unassigned
        $case = $this->getAs($c, "/api/v1/customer/shipments/{$ship}/clearance")->assertOk()->assertJsonPath('data.status', 'awaiting_assignment')->json('data.id');
        $this->getAs($stranger, "/api/v1/customer/shipments/{$ship}/clearance")->assertStatus(404);
        $this->getAs($broker, "/api/v1/broker/cases/{$case}")->assertStatus(404); // not assigned to this office yet
        $go('in_clearance')->assertStatus(409)->assertJsonPath('code', 'clearance_not_assigned');
        $this->sendAs($s, 'POST', "/api/v1/admin/clearance-cases/{$case}/assign", ['organization_id' => $p['company']->id])->assertStatus(422)->assertJsonPath('code', 'office_not_eligible');
        $this->sendAs($s, 'POST', "/api/v1/admin/clearance-cases/{$case}/assign", ['organization_id' => $p['office']->id])->assertOk()->assertJsonPath('data.status', 'awaiting_documents');
        $go('in_clearance')->assertOk();
        $this->getAs($broker, "/api/v1/broker/cases/{$case}")->assertOk();

        $kinds = (array) config('portak_clearance.required_kinds');
        $docs = [];
        foreach ($kinds as $i => $kind) {
            $file = $this->uploadPng($c, 'clearance_document');
            $r = $this->sendAs($c, 'POST', "/api/v1/customer/shipments/{$ship}/clearance/documents", ['kind' => $kind, 'file_id' => $file])->assertStatus(201);
            $docs[$kind] = $file;
            $this->assertSame($i === count($kinds) - 1 ? 'in_review' : 'awaiting_documents', $r->json('data.status'));
        }
        $this->sendAs($c, 'POST', "/api/v1/customer/shipments/{$ship}/clearance/documents", ['kind' => 'packing_list', 'file_id' => $docs['packing_list']])->assertStatus(422)->assertJsonPath('code', 'document_file_invalid'); // reuse
        $this->sendAs($stranger, 'POST', "/api/v1/customer/shipments/{$ship}/clearance/documents", ['kind' => 'other', 'file_id' => $docs['packing_list']])->assertStatus(404);
        $this->sendAs($c, 'DELETE', "/api/v1/files/{$docs['packing_list']}")->assertStatus(409)->assertJsonPath('code', 'file_in_use');

        // the assigned office reads the customer's document (linked access); a stranger does not
        $this->getAs($broker, "/api/v1/files/{$docs['packing_list']}")->assertOk();
        $this->getAs($stranger, "/api/v1/files/{$docs['packing_list']}")->assertStatus(404);
        $this->getAs($owner, "/api/v1/files/{$docs['packing_list']}")->assertStatus(404);

        // duties only after EVERY document is accepted; a rejection returns the case to the customer
        $detail = $this->getAs($broker, "/api/v1/broker/cases/{$case}")->assertOk()->json('data.documents');
        $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/duties", ['currency' => 'SDG', 'lines' => [['label' => 'Duty', 'amount_minor' => 1000]]])->assertStatus(409)->assertJsonPath('code', 'documents_not_accepted');
        $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/documents/{$detail[0]['id']}/review", ['decision' => 'reject'])->assertStatus(422); // reason required
        $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/documents/{$detail[0]['id']}/review", ['decision' => 'reject', 'reason' => 'blurry'])->assertOk()->assertJsonPath('data.status', 'awaiting_customer');
        $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/documents/{$detail[0]['id']}/review", ['decision' => 'accept'])->assertStatus(409)->assertJsonPath('code', 'case_not_in_review');
        $again = $this->uploadPng($c, 'clearance_document');
        $this->sendAs($c, 'POST', "/api/v1/customer/shipments/{$ship}/clearance/documents", ['kind' => $detail[0]['kind'], 'file_id' => $again])->assertStatus(201)->assertJsonPath('data.status', 'in_review');
        $fresh = $this->getAs($broker, "/api/v1/broker/cases/{$case}")->json('data.documents');
        foreach ($fresh as $d) {
            if ($d['status'] === 'pending') {
                $r = $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/documents/{$d['id']}/review", ['decision' => 'accept'])->assertOk();
            }
        }
        $this->assertSame('docs_accepted', $r->json('data.status'));
        $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/clear")->assertStatus(409)->assertJsonPath('code', 'duties_not_assessed');
        $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/duties", ['currency' => 'SDG', 'lines' => [['label' => 'Customs duty', 'amount_minor' => 120_000], ['label' => 'Stamp', 'amount_minor' => 5_000]]])
            ->assertOk()->assertJsonPath('data.status', 'duties_assessed')->assertJsonPath('data.duties.total_minor', 125_000);
        // Step 08: the assessment becomes ONE proposed duties charge; a re-assessment voids the old unpaid one and replaces it.
        $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/duties", ['currency' => 'SDG', 'lines' => [['label' => 'Customs duty', 'amount_minor' => 120_000], ['label' => 'Stamp', 'amount_minor' => 5_000]]])->assertOk();
        $this->assertSame(5, DB::table('charges')->where('shipment_id', $ship)->count());
        $this->assertSame(1, DB::table('charges')->where('shipment_id', $ship)->where('status', 'void')->count());
        $this->assertSame(1, DB::table('charges')->where('shipment_id', $ship)->where('source', 'customs_duties')->where('status', 'proposed')->where('amount_minor', 125_000)->count());

        $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/hold", ['reason' => 'inspection'])->assertOk();
        $this->assertSame('customs_hold', DB::table('shipments')->where('id', $ship)->value('status'));
        $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/clear")->assertStatus(409)->assertJsonPath('code', 'stage_not_applicable');
        $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/resume")->assertOk();
        $this->sendAs($broker, 'POST', "/api/v1/broker/cases/{$case}/clear")->assertOk()->assertJsonPath('data.status', 'cleared');
        $this->assertSame('customs_released', DB::table('shipments')->where('id', $ship)->value('status'));

        // ---- warehouse -> transport job
        $this->assertSame(0, DB::table('transport_jobs')->count());
        $go('in_warehouse')->assertOk();
        $job = (string) DB::table('transport_jobs')->where('shipment_id', $ship)->value('id');
        $this->assertNotSame('', $job);
        $this->getAs($owner, "/api/v1/transport/jobs/{$job}")->assertStatus(404); // not offered to this company yet
        $this->assertSame([], $this->getAs($owner, '/api/v1/transport/jobs')->assertOk()->json('data'));
        $go('transport_assigned')->assertStatus(409)->assertJsonPath('code', 'stage_managed_by_module');

        $this->sendAs($s, 'POST', "/api/v1/admin/transport/jobs/{$job}/offer", ['organization_id' => $p['office']->id])->assertStatus(422)->assertJsonPath('code', 'company_not_eligible');
        $this->sendAs($s, 'POST', "/api/v1/admin/transport/jobs/{$job}/offer", ['organization_id' => $p['company']->id])->assertOk()->assertJsonPath('data.status', 'offered');
        $this->sendAs($s, 'POST', "/api/v1/admin/transport/jobs/{$job}/offer", ['organization_id' => $p['otherCompany']->id])->assertStatus(409)->assertJsonPath('code', 'job_not_offerable'); // one at a time
        $this->getAs($otherOwner, "/api/v1/transport/jobs/{$job}")->assertStatus(404);
        $this->getAs($owner, "/api/v1/transport/jobs/{$job}")->assertOk()->assertJsonPath('data.offer.status', 'pending');
        $this->assertContains('transport_offer_received', array_column($this->getAs($owner, '/api/v1/notifications')->assertOk()->json('data'), 'type'));

        // staff withdraw, then re-offer to the other company that declines; the first company may be offered again
        $this->sendAs($s, 'POST', "/api/v1/admin/transport/jobs/{$job}/withdraw-offer")->assertOk()->assertJsonPath('data.status', 'pending_offer');
        $this->sendAs($s, 'POST', "/api/v1/admin/transport/jobs/{$job}/offer", ['organization_id' => $p['otherCompany']->id])->assertOk();
        // a withdrawn offer cannot be answered (409 with full visibility, 404 once RLS hides the job)
        $this->assertContains($this->sendAs($owner, 'POST', "/api/v1/transport/jobs/{$job}/accept")->status(), [404, 409]);
        $this->sendAs($otherOwner, 'POST', "/api/v1/transport/jobs/{$job}/decline", ['reason' => 'no trucks'])->assertOk();
        $this->sendAs($s, 'POST', "/api/v1/admin/transport/jobs/{$job}/offer", ['organization_id' => $p['otherCompany']->id])->assertStatus(409)->assertJsonPath('code', 'company_already_tried');
        $this->sendAs($s, 'POST', "/api/v1/admin/transport/jobs/{$job}/offer", ['organization_id' => $p['company']->id])->assertOk();

        // fleet
        $veh = (int) $this->sendAs($owner, 'POST', '/api/v1/transport/vehicles', ['plate_number' => 'KRT-1', 'type' => 'truck', 'capacity_kg' => 9000])->assertStatus(201)->json('data.id');
        $this->sendAs($owner, 'POST', '/api/v1/transport/vehicles', ['plate_number' => 'KRT-1', 'type' => 'truck'])->assertStatus(409);
        $otherVeh = (int) $this->sendAs($otherOwner, 'POST', '/api/v1/transport/vehicles', ['plate_number' => 'OMD-1', 'type' => 'van'])->assertStatus(201)->json('data.id');
        $this->sendAs($owner, 'POST', '/api/v1/transport/drivers', ['user_id' => $p['broker']->id])->assertStatus(422)->assertJsonPath('code', 'driver_not_a_member');
        $drv = (int) $this->sendAs($owner, 'POST', '/api/v1/transport/drivers', ['user_id' => $p['driverUser']->id, 'licence_no' => 'D-9', 'licence_expiry' => now()->addYear()->toDateString()])->assertStatus(201)->json('data.id');
        $this->assertCount(1, $this->getAs($owner, '/api/v1/transport/drivers')->json('data'));
        $this->assertSame([], $this->getAs($otherOwner, '/api/v1/transport/drivers')->json('data'));

        // company accepts (final, no counter price) -> deadline from the setting
        $this->sendAs($owner, 'POST', "/api/v1/transport/jobs/{$job}/assign", ['driver_id' => $drv, 'vehicle_id' => $veh])->assertStatus(404);
        $this->sendAs($owner, 'POST', "/api/v1/transport/jobs/{$job}/accept")->assertOk()->assertJsonPath('data.status', 'awaiting_driver_assignment');
        $this->assertNotNull(DB::table('transport_jobs')->where('id', $job)->value('driver_assignment_deadline_at'));
        $this->sendAs($owner, 'POST', "/api/v1/transport/jobs/{$job}/accept")->assertStatus(409)->assertJsonPath('code', 'offer_not_pending');
        $this->sendAs($owner, 'POST', "/api/v1/transport/jobs/{$job}/assign", ['driver_id' => $drv, 'vehicle_id' => $otherVeh])->assertStatus(422)->assertJsonPath('code', 'driver_or_vehicle_not_available');

        // assignment is not acceptance: the driver answers; a rejection returns the task to the company
        $trip = (string) $this->sendAs($owner, 'POST', "/api/v1/transport/jobs/{$job}/assign", ['driver_id' => $drv, 'vehicle_id' => $veh])->assertStatus(201)->assertJsonPath('data.status', 'pending_driver_response')->json('data.id');
        $this->assertSame('in_warehouse', DB::table('shipments')->where('id', $ship)->value('status'));
        $this->getAs($driver, '/api/v1/driver/trips')->assertOk()->assertJsonCount(1, 'data');
        $this->sendAs($driver, 'POST', "/api/v1/driver/trips/{$trip}/start")->assertStatus(409)->assertJsonPath('code', 'trip_not_startable');
        $this->sendAs($driver, 'POST', "/api/v1/driver/trips/{$trip}/reject", ['reason' => 'sick'])->assertOk()->assertJsonPath('data.status', 'driver_rejected');
        $this->assertSame('awaiting_driver_assignment', DB::table('transport_jobs')->where('id', $job)->value('status'));
        $this->assertContains('transport_trip_rejected', array_column($this->getAs($owner, '/api/v1/notifications')->assertOk()->json('data'), 'type'));
        $trip = (string) $this->sendAs($owner, 'POST', "/api/v1/transport/jobs/{$job}/assign", ['driver_id' => $drv, 'vehicle_id' => $veh])->assertStatus(201)->json('data.id');
        $this->sendAs($driver, 'POST', "/api/v1/driver/trips/{$trip}/accept")->assertOk()->assertJsonPath('data.status', 'driver_accepted');
        $this->assertSame('transport_assigned', DB::table('shipments')->where('id', $ship)->value('status'));
        $this->assertSame(2, DB::table('trip_driver_responses')->count());

        // execution
        $this->sendAs($driver, 'POST', "/api/v1/driver/trips/{$trip}/deliver", ['recipient_name' => 'Omar'])->assertStatus(409)->assertJsonPath('code', 'trip_not_deliverable');
        $this->sendAs($driver, 'POST', "/api/v1/driver/trips/{$trip}/start")->assertOk()->assertJsonPath('data.status', 'in_transit');
        $this->assertSame('inland_in_transit', DB::table('shipments')->where('id', $ship)->value('status'));
        $this->sendAs($driver, 'POST', "/api/v1/driver/trips/{$trip}/deliver", [])->assertStatus(422); // recipient name is required
        $proof = $this->uploadPng($driver, 'delivery_proof');
        $this->sendAs($driver, 'POST', "/api/v1/driver/trips/{$trip}/deliver", ['recipient_name' => 'Omar', 'note' => 'left at gate', 'proof_file_id' => $proof])
            ->assertOk()->assertJsonPath('data.status', 'delivered')->assertJsonPath('data.delivery.recipient_name', 'Omar');
        $this->assertSame('delivered', DB::table('shipments')->where('id', $ship)->value('status'));
        $this->assertSame('delivered', DB::table('transport_jobs')->where('id', $job)->value('status'));
        $this->getAs($c, "/api/v1/files/{$proof}")->assertOk(); // the customer can see the proof
        $this->getAs($stranger, "/api/v1/files/{$proof}")->assertStatus(404);
        $this->sendAs($driver, 'DELETE', "/api/v1/files/{$proof}")->assertStatus(409)->assertJsonPath('code', 'file_in_use');
        $go('closed')->assertStatus(409)->assertJsonPath('code', 'charges_outstanding'); // unpaid charges block closing (Step 08)
        if ($afterDelivery !== null) {
            $afterDelivery($ship, $trip);
        }
    }
}
