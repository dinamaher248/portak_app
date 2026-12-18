<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Step 09 fixtures + the two new import journeys through the HTTP API (Path 1: China Partner sourcing, Path 2: Bill of Lading).
 * Used twice: with the default (owner) connection and with the restricted runtime role. Needs BuildsShipments and RunsLogisticsJourney.
 */
trait RunsImportPaths
{
    /** Live catalogue with the REAL seeded forms of both new paths. */
    protected function liveImportCatalogue(): void
    {
        $this->liveCatalogue();
        $actor = $this->staff([], 'admin')->id;
        $this->goLiveSeeded('import_new_importer', $actor);
        $this->goLiveSeeded('import_already_shipped', $actor);
        $this->feeRule('customs_clearance', 100_000);
    }

    /** Test-connection reads: as the table owner when the connection is the restricted runtime role (RLS would hide the rows). */
    private function ro(callable $read): mixed
    {
        if (method_exists($this, 'asOwner') && DB::getDriverName() === 'pgsql' && DB::selectOne('select current_user as u')->u === (string) config('portak_database.runtime_role', 'portak_app')) {
            return $this->asOwner($read);
        }

        return $read();
    }

    /** @return array<string, mixed> created BEFORE the connection may be switched to the runtime role */
    protected function importParties(): array
    {
        $partner = $this->organization('china_partner', 'active', 'Guangzhou Sourcing');
        $partnerUser = $this->grant(User::factory()->create(), 'china_partner_admin', $partner);
        $otherPartner = $this->organization('china_partner', 'active', 'Shenzhen Trading');
        $otherPartnerUser = $this->grant(User::factory()->create(), 'china_partner_staff', $otherPartner);
        $office = $this->organization('customs_office', 'active', 'Port Office');
        $broker = $this->grant(User::factory()->create(), 'customs_broker', $office);
        $otherOffice = $this->organization('customs_office', 'active', 'Other Office');
        $otherBroker = $this->grant(User::factory()->create(), 'customs_broker', $otherOffice);
        $company = $this->organization('transport_company', 'active', 'Fast Trucks');
        $owner = $this->grant(User::factory()->create(), 'transport_owner', $company);
        DB::table('customs_licences')->insert([
            'organization_id' => $office->id, 'holder_user_id' => $broker->id, 'licence_no' => 'SD-9', 'issuing_authority' => 'SCA', 'country_code' => 'SD',
            'valid_from' => now()->subDay()->toDateString(), 'valid_to' => now()->addYear()->toDateString(), 'status' => 'active', 'source' => 'own',
            'created_by' => $broker->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return compact('partner', 'partnerUser', 'otherPartner', 'otherPartnerUser', 'office', 'broker', 'otherOffice', 'otherBroker', 'company', 'owner');
    }

    /** A submitted `new_importer` request with real spec files. @return array{request: string, file: string} */
    protected function submittedNewImporter(string $c, string $name = 'LED panel 60W'): array
    {
        $id = (string) $this->sendAs($c, 'POST', '/api/v1/customer/shipment-requests', ['entry_path' => 'new_importer'])->assertStatus(201)->json('data.id');
        $file = $this->uploadPng($c, 'form_attachment');
        $sub = (string) $this->sendAs($c, 'POST', '/api/v1/customer/services/import_new_importer/submissions', [
            'form_version' => 1, 'answers' => ['product_name' => $name, 'product_description' => '60W, 4000K, IP65', 'quantity' => 500, 'delivery_city' => 'Khartoum'],
            'files' => ['specification_files' => [$file]],
        ])->assertStatus(201)->json('data.id');
        $this->sendAs($c, 'PUT', "/api/v1/customer/shipment-requests/{$id}/forms", ['submission_id' => $sub])->assertOk();
        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');

        return ['request' => $id, 'file' => $file];
    }

    /** A submitted `already_shipped` request with a B/L. @param list<string> $services @return array{request: string, file: string} */
    protected function submittedAlreadyShipped(string $c, string $blNumber = 'MEDU1234567', array $services = ['customs_clearance']): array
    {
        $id = (string) $this->sendAs($c, 'POST', '/api/v1/customer/shipment-requests', ['entry_path' => 'already_shipped'])->assertStatus(201)->json('data.id');
        $this->sendAs($c, 'PUT', "/api/v1/customer/shipment-requests/{$id}/services", ['services' => $services])->assertOk();
        $this->attachBl($c, $id, $blNumber, $file);
        foreach ($services as $s) {
            $this->sendAs($c, 'PUT', "/api/v1/customer/shipment-requests/{$id}/forms", ['submission_id' => $this->fillForm($c, $s), 'service' => $s])->assertOk();
        }
        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');

        return ['request' => $id, 'file' => $file];
    }

    protected function attachBl(string $c, string $request, string $blNumber, ?string &$file = null): void
    {
        $file = $this->uploadPng($c, 'form_attachment');
        $sub = (string) $this->sendAs($c, 'POST', '/api/v1/customer/services/import_already_shipped/submissions', [
            'form_version' => 1, 'answers' => ['goods_description' => 'LED panels', 'bl_number' => $blNumber, 'port_of_loading' => 'Guangzhou', 'port_of_discharge' => 'Port Sudan', 'expected_arrival' => now()->addDays(30)->toDateString()],
            'files' => ['bill_of_lading' => [$file]],
        ])->assertStatus(201)->json('data.id');
        $this->sendAs($c, 'PUT', "/api/v1/customer/shipment-requests/{$request}/forms", ['submission_id' => $sub])->assertOk();
    }

    /** @param array<string, mixed> $p */
    protected function path1Journey(array $p, string $c, string $s, string $stranger): void
    {
        $partner = $this->loginAs($p['partnerUser'], 'china_partner_portal');
        $other = $this->loginAs($p['otherPartnerUser'], 'china_partner_portal');
        $r = $this->submittedNewImporter($c);
        $req = $r['request'];
        $quote = $this->ro(fn () => (string) DB::table('customer_quotes')->where('request_id', $req)->value('id'));

        // No partner price yet: the quote cannot be issued.
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/issue")->assertStatus(409)->assertJsonPath('code', 'sourcing_quote_missing');

        // assignment rules
        $this->sendAs($s, 'POST', "/api/v1/admin/shipment-requests/{$req}/sourcing/assign", ['partner_organization_id' => $p['company']->id])->assertStatus(422)->assertJsonPath('code', 'partner_not_eligible');
        $this->assertContains($p['partner']->id, array_column($this->getAs($s, '/api/v1/admin/china-partners')->assertOk()->json('data'), 'id'));
        $this->sendAs($s, 'POST', "/api/v1/admin/shipment-requests/{$req}/sourcing/assign", ['partner_organization_id' => $p['partner']->id])->assertStatus(201);
        $this->sendAs($s, 'POST', "/api/v1/admin/shipment-requests/{$req}/sourcing/assign", ['partner_organization_id' => $p['otherPartner']->id])->assertStatus(409)->assertJsonPath('code', 'assignment_exists');

        // the partner sees the specification, never the customer
        $jobs = $this->getAs($partner, '/api/v1/china/jobs')->assertOk()->json('data');
        $this->assertCount(1, $jobs);
        $job = $jobs[0]['id'];
        $detail = $this->getAs($partner, "/api/v1/china/jobs/{$job}")->assertOk();
        $detail->assertJsonPath('data.spec.product_name', 'LED panel 60W')->assertJsonPath('data.status', 'offered')->assertJsonPath('data.files.0.file_id', $r['file']);
        $raw = (string) $detail->getContent();
        foreach ([$req, $this->ro(fn () => (string) DB::table('shipment_requests')->where('id', $req)->value('reference'))] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }
        $this->getAs($partner, "/api/v1/files/{$r['file']}")->assertOk(); // the specification file (linked access)
        $this->getAs($other, "/api/v1/files/{$r['file']}")->assertStatus(404);
        $this->getAs($stranger, "/api/v1/files/{$r['file']}")->assertStatus(404);
        $this->assertSame([], $this->getAs($other, '/api/v1/china/jobs')->assertOk()->json('data'));
        $this->getAs($other, "/api/v1/china/jobs/{$job}")->assertStatus(404);
        $this->getAs($c, "/api/v1/china/jobs")->assertStatus(403);
        $this->getAs($partner, '/api/v1/admin/sourcing')->assertStatus(403);

        // quotation needs an accepted job; the content is validated
        $items = [['kind' => 'goods', 'description' => 'LED panels x500', 'amount_minor' => 900_000], ['kind' => 'delivery', 'description' => 'Sea freight to Port Sudan + inland', 'amount_minor' => 150_000]];
        $body = ['currency' => 'CNY', 'valid_until' => now()->addDays(20)->toDateString(), 'lead_time_days' => 25, 'items' => $items];
        $this->sendAs($partner, 'POST', "/api/v1/china/jobs/{$job}/quotations", $body)->assertStatus(409)->assertJsonPath('code', 'job_not_accepted');
        $this->sendAs($partner, 'POST', "/api/v1/china/jobs/{$job}/advance")->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->sendAs($partner, 'POST', "/api/v1/china/jobs/{$job}/advance")->assertStatus(409);
        $this->sendAs($partner, 'POST', "/api/v1/china/jobs/{$job}/quotations", ['currency' => 'EUR'] + $body)->assertStatus(422)->assertJsonPath('code', 'quotation_invalid');
        $this->sendAs($partner, 'POST', "/api/v1/china/jobs/{$job}/quotations", ['items' => [$items[1]]] + $body)->assertStatus(422)->assertJsonPath('code', 'quotation_invalid'); // no goods item
        $this->sendAs($partner, 'POST', "/api/v1/china/jobs/{$job}/quotations", ['valid_until' => now()->subDay()->toDateString()] + $body)->assertStatus(422);
        $v1 = $this->sendAs($partner, 'POST', "/api/v1/china/jobs/{$job}/quotations", $body)->assertStatus(201)->assertJsonPath('data.status', 'quoted')->json('data.quotations.0');
        $this->assertSame(1_050_000, $v1['total_minor']);

        // questions go through Portak
        $this->sendAs($s, 'POST', "/api/v1/admin/shipment-requests/{$req}/sourcing/clarifications", ['message' => 'Is IP65 certified?'])->assertOk();
        $this->sendAs($partner, 'POST', "/api/v1/china/jobs/{$job}/clarifications", ['message' => 'Yes, CE and RoHS.'])->assertStatus(201);
        $thread = $this->getAs($partner, "/api/v1/china/jobs/{$job}")->json('data.clarifications');
        $this->assertSame(['portak_to_partner', 'partner_to_portak'], array_column($thread, 'direction'));
        $this->sendAs($other, 'POST', "/api/v1/china/jobs/{$job}/clarifications", ['message' => 'intruder'])->assertStatus(404);

        // v2 supersedes v1; staff adopt v2 and set the CUSTOMER price themselves
        $v2 = $this->sendAs($partner, 'POST', "/api/v1/china/jobs/{$job}/quotations", ['lead_time_days' => 20] + $body)->assertStatus(201)->json('data.quotations');
        $this->assertSame(['superseded', 'submitted'], array_column($v2, 'status'));
        $this->sendAs($s, 'POST', "/api/v1/admin/shipment-requests/{$req}/sourcing/adopt", ['quotation_id' => $v2[0]['id'], 'customer_amount_minor' => 5_000_000])->assertStatus(404); // superseded
        $this->sendAs($s, 'POST', "/api/v1/admin/shipment-requests/{$req}/sourcing/adopt", ['quotation_id' => $v2[1]['id'], 'customer_amount_minor' => 5_000_000])->assertOk()->assertJsonPath('data.sourcing.adoption.customer_amount_minor', 5_000_000);
        $this->sendAs($partner, 'POST', "/api/v1/china/jobs/{$job}/quotations", $body)->assertStatus(409)->assertJsonPath('code', 'quotation_adopted');
        $seen = (string) $this->getAs($partner, "/api/v1/china/jobs/{$job}")->getContent();
        $this->assertStringNotContainsString('5000000', $seen);
        $this->assertStringNotContainsString('customer_amount', $seen);

        // the customer quote: sourcing line + local costs, never the partner's price
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/rebuild")->assertOk()->assertJsonPath('data.total_minor', 5_000_000);
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/lines", ['lines' => [['description' => ['en' => 'Local handling', 'ar' => 'مناولة محلية'], 'amount_minor' => 100_000]]])->assertOk()->assertJsonPath('data.total_minor', 5_100_000);
        $this->sendAs($s, 'PUT', "/api/v1/admin/quotes/{$quote}/lines", ['lines' => [['description' => ['en' => 'Everything'], 'amount_minor' => 9_000_000]]])->assertOk();
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/issue")->assertStatus(409)->assertJsonPath('code', 'sourcing_line_missing'); // the sourcing line was thrown away
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/rebuild")->assertOk();
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/lines", ['lines' => [['description' => ['en' => 'Local handling'], 'amount_minor' => 100_000]]])->assertOk();
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/issue")->assertOk();
        $cq = $this->getAs($c, "/api/v1/customer/quotes/{$quote}")->assertOk();
        $cq->assertJsonPath('data.total_minor', 5_100_000);
        $raw = (string) $cq->getContent();
        foreach (['Guangzhou', 'CNY', 'sourcing', '1050000', 'LED panels x500'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }

        // acceptance converges: derived services in scope, first stage is procurement
        $ship = (string) $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$quote}/accept")->assertOk()->json('data.shipment.id');
        $scope = $this->ro(fn () => DB::table('shipment_services as ss')->join('services as sv', 'sv.id', '=', 'ss.service_id')->where('ss.shipment_id', $ship)->pluck('sv.key')->all());
        foreach (['sea_freight', 'customs_clearance', 'inland_transport'] as $key) {
            $this->assertContains($key, $scope);
        }
        $this->assertNotContains('shipment_follow_up', $scope); // not live in this catalogue
        $go = fn (string $to) => $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/advance", ['to' => $to]);
        $go('international_transit')->assertStatus(409)->assertJsonPath('code', 'stage_not_applicable'); // procurement first
        $go('procurement')->assertOk();
        $go('international_transit')->assertOk();

        // the ended request closes the partner's assignment
        $this->artisan('portak:sourcing:sync')->assertExitCode(0);
        $this->getAs($partner, "/api/v1/china/jobs/{$job}")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->sendAs($partner, 'POST', "/api/v1/china/jobs/{$job}/clarifications", ['message' => 'late'])->assertStatus(409);
        $this->getAs($c, "/api/v1/customer/shipments/{$ship}/tracking")->assertOk()->assertJsonPath('data.events', []);
    }

    /** @param array<string, mixed> $p */
    protected function path2Journey(array $p, string $c, string $s, string $stranger): void
    {
        $broker = $this->loginAs($p['broker'], 'broker_app');
        $otherBroker = $this->loginAs($p['otherBroker'], 'broker_app');
        $owner = $this->loginAs($p['owner'], 'transport_portal');
        $partner = $this->loginAs($p['partnerUser'], 'china_partner_portal');

        $r = $this->submittedAlreadyShipped($c);
        $req = $r['request'];
        $quote = (string) DB::table('customer_quotes')->where('request_id', $req)->value('id');
        $bl = $this->ro(fn () => (string) DB::table('bills_of_lading')->where('request_id', $req)->value('id'));

        $this->assertNull($this->ro(fn () => DB::table('sourcing_requests')->where('request_id', $req)->first())); // Paths 2/3 never create sourcing
        $this->sendAs($s, 'POST', "/api/v1/admin/shipment-requests/{$req}/sourcing/assign", ['partner_organization_id' => $p['partner']->id])->assertStatus(409)->assertJsonPath('code', 'sourcing_not_applicable');
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/issue")->assertStatus(409)->assertJsonPath('code', 'bl_not_verified');
        $this->getAs($c, "/api/v1/customer/shipment-requests/{$req}/bill-of-lading")->assertOk()->assertJsonPath('data.0.status', 'uploaded')->assertJsonPath('data.0.version', 1);
        $this->getAs($stranger, "/api/v1/customer/shipment-requests/{$req}/bill-of-lading")->assertStatus(404);

        // review: a rejection returns the request to the customer, who corrects and resubmits a NEW version
        $this->sendAs($s, 'POST', "/api/v1/admin/bills-of-lading/{$bl}/start-review")->assertOk()->assertJsonPath('data.status', 'under_review');
        $this->sendAs($s, 'POST', "/api/v1/admin/bills-of-lading/{$bl}/reject")->assertStatus(422);
        $this->sendAs($s, 'POST', "/api/v1/admin/bills-of-lading/{$bl}/reject", ['reason' => 'Unreadable scan'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->getAs($c, "/api/v1/customer/shipment-requests/{$req}")->assertJsonPath('data.status', 'awaiting_customer')->assertJsonPath('data.staff_message', 'Unreadable scan');
        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$req}/submit")->assertStatus(409)->assertJsonPath('code', 'bl_unchanged');
        $this->attachBl($c, $req, 'MEDU1234567', $file2);
        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$req}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');
        $versions = $this->getAs($c, "/api/v1/customer/shipment-requests/{$req}/bill-of-lading")->assertOk()->json('data');
        $this->assertSame([2, 1], array_column($versions, 'version'));
        $this->assertSame(['uploaded', 'rejected'], array_column($versions, 'status'));
        $this->sendAs($s, 'POST', "/api/v1/admin/bills-of-lading/{$bl}/verify", ['carrier' => 'MSC'])->assertStatus(409)->assertJsonPath('code', 'bl_not_reviewable'); // an old version
        $bl2 = $versions[0]['id'];
        $quote = $this->ro(fn () => (string) DB::table('customer_quotes')->where('request_id', $req)->where('status', 'draft')->value('id')); // the rejected B/L withdrew the old draft

        // another customer cannot reuse a live B/L number; the carrier is required to verify
        $dup = $this->sendAs($stranger, 'POST', '/api/v1/customer/shipment-requests', ['entry_path' => 'already_shipped'])->assertStatus(201)->json('data.id');
        $this->sendAs($stranger, 'PUT', "/api/v1/customer/shipment-requests/{$dup}/services", ['services' => ['customs_clearance']])->assertOk();
        $this->attachBl($stranger, $dup, 'MEDU1234567');
        $this->sendAs($stranger, 'PUT', "/api/v1/customer/shipment-requests/{$dup}/forms", ['submission_id' => $this->fillForm($stranger, 'customs_clearance'), 'service' => 'customs_clearance'])->assertOk();
        $this->sendAs($stranger, 'POST', "/api/v1/customer/shipment-requests/{$dup}/submit")->assertStatus(409)->assertJsonPath('code', 'bl_duplicate');

        $this->sendAs($s, 'POST', "/api/v1/admin/bills-of-lading/{$bl2}/verify", [])->assertStatus(422);
        $this->sendAs($s, 'POST', "/api/v1/admin/bills-of-lading/{$bl2}/verify", ['carrier' => 'MSC', 'vessel' => 'MSC Aurora', 'voyage' => '112E', 'eta' => now()->addDays(28)->toDateString(), 'containers' => [['number' => 'MSCU1234567', 'type' => '40HC']]])
            ->assertOk()->assertJsonPath('data.status', 'verified')->assertJsonPath('data.containers.0.number', 'MSCU1234567');
        $this->sendAs($s, 'POST', "/api/v1/admin/bills-of-lading/{$bl2}/reject", ['reason' => 'late'])->assertStatus(409); // frozen once verified
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/issue")->assertOk();
        $cq = $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$quote}/accept")->assertOk();
        $ship = (string) $cq->json('data.shipment.id');

        // the sea leg is tracked even though no sea service was chosen; the first stage is international_transit
        $this->getAs($c, "/api/v1/customer/shipments/{$ship}")->assertJsonPath('data.next_stages.0', 'international_transit');
        $ev = fn (array $d) => $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/tracking-events", $d);
        $ev(['type' => 'departed', 'occurred_at' => now()->subDay()->toIso8601String(), 'location' => 'Guangzhou'])->assertStatus(201)->assertJsonPath('data.stage_moved', false);
        $ev(['type' => 'eta_changed', 'occurred_at' => now()->toIso8601String()])->assertStatus(422)->assertJsonPath('code', 'tracking_eta_required');
        $ev(['type' => 'delay', 'occurred_at' => now()->addDay()->toIso8601String()])->assertStatus(422)->assertJsonPath('code', 'tracking_time_invalid');
        $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/advance", ['to' => 'international_transit'])->assertOk();
        $newEta = now()->addDays(35)->toDateString();
        $ev(['type' => 'eta_changed', 'occurred_at' => now()->toIso8601String(), 'eta' => $newEta, 'location' => 'Singapore'])->assertStatus(201);
        $this->assertSame(2, $this->ro(fn () => DB::table('user_notifications')->whereIn('type', ['shipment_eta_changed', 'shipment_departed'])->count()));

        $t = $this->getAs($c, "/api/v1/customer/shipments/{$ship}/tracking")->assertOk();
        $t->assertJsonPath('data.eta', $newEta)->assertJsonPath('data.bill_of_lading.carrier', 'MSC');
        $this->assertSame(['departed', 'eta_changed'], array_column($t->json('data.events'), 'type'));
        $this->getAs($stranger, "/api/v1/customer/shipments/{$ship}/tracking")->assertStatus(404);
        $this->getAs($owner, "/api/v1/customer/shipments/{$ship}/tracking")->assertStatus(403);
        $this->getAs($partner, "/api/v1/customer/shipments/{$ship}/tracking")->assertStatus(403);

        // an `arrived` event drives international_transit -> arrived through the lifecycle service
        $ev(['type' => 'arrived', 'occurred_at' => now()->toIso8601String(), 'location' => 'Port Sudan'])->assertStatus(201)->assertJsonPath('data.stage_moved', true);
        $this->getAs($c, "/api/v1/customer/shipments/{$ship}")->assertJsonPath('data.status', 'arrived');
        $ev(['type' => 'other', 'occurred_at' => now()->toIso8601String()])->assertStatus(201)->assertJsonPath('data.stage_moved', false);

        // the assigned customs office reads tracking and the B/L file; another office does not
        $case = $this->ro(fn () => (string) DB::table('clearance_cases')->where('shipment_id', $ship)->value('id'));
        $this->sendAs($s, 'POST', "/api/v1/admin/clearance-cases/{$case}/assign", ['organization_id' => $p['office']->id])->assertOk();
        $this->getAs($broker, "/api/v1/broker/cases/{$case}/tracking")->assertOk()->assertJsonPath('data.bill_of_lading.bl_number', 'MEDU1234567');
        $this->getAs($otherBroker, "/api/v1/broker/cases/{$case}/tracking")->assertStatus(404);
        $this->getAs($broker, "/api/v1/files/{$file2}")->assertOk();
        $this->getAs($otherBroker, "/api/v1/files/{$file2}")->assertStatus(404);
        $this->getAs($owner, "/api/v1/files/{$file2}")->assertStatus(404);
        $this->getAs($partner, "/api/v1/files/{$file2}")->assertStatus(404);
        $this->sendAs($c, 'POST', "/api/v1/admin/shipments/{$ship}/tracking-events", ['type' => 'other', 'occurred_at' => now()->toIso8601String()])->assertStatus(403);
    }
}
