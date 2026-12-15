<?php

declare(strict_types=1);

namespace Tests\Feature\Shipments;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsForms;
use Tests\Support\BuildsShipments;

/** Step 06: request -> quote -> acceptance -> shipment, through the real HTTP API. */
final class ShipmentFlowTest extends AuthzTestCase
{
    use BuildsForms;
    use BuildsShipments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->liveCatalogue();
    }

    public function test_only_the_already_purchased_path_is_open_today(): void
    {
        $t = $this->customerToken();
        foreach (['new_importer', 'already_shipped'] as $path) {
            $this->sendAs($t, 'POST', '/api/v1/customer/shipment-requests', ['entry_path' => $path])->assertStatus(409)->assertJsonPath('code', 'entry_path_not_available');
        }
        $this->sendAs($t, 'POST', '/api/v1/customer/shipment-requests', ['entry_path' => 'teleport'])->assertStatus(422);
        $this->assertSame(0, DB::table('shipment_requests')->count());

        // A config flag alone can never open a path whose code does not exist.
        config(['portak_shipments.enabled_paths' => ['already_purchased', 'new_importer', 'already_shipped']]);
        $this->sendAs($t, 'POST', '/api/v1/customer/shipment-requests', ['entry_path' => 'new_importer'])->assertStatus(409);
        $this->sendAs($t, 'POST', '/api/v1/customer/shipment-requests', ['entry_path' => 'already_purchased'])->assertStatus(201)->assertJsonPath('data.status', 'draft');
    }

    public function test_service_selection_follows_the_path_rules(): void
    {
        $t = $this->customerToken();
        $id = $this->sendAs($t, 'POST', '/api/v1/customer/shipment-requests', ['entry_path' => 'already_purchased'])->json('data.id');
        $this->goLive('shipment_follow_up', $this->staff([], 'admin')->id); // active, but not available on this path

        $this->sendAs($t, 'PUT', "/api/v1/customer/shipment-requests/{$id}/services", ['services' => ['shipment_follow_up']])->assertStatus(422)->assertJsonPath('code', 'service_not_selectable');
        $this->sendAs($t, 'PUT', "/api/v1/customer/shipment-requests/{$id}/services", ['services' => ['no_such_service']])->assertStatus(422);
        $r = $this->sendAs($t, 'PUT', "/api/v1/customer/shipment-requests/{$id}/services", ['services' => ['sea_freight', 'sea_freight']])->assertOk();
        $this->assertSame(['sea_freight'], $r->json('data.services'));
        $this->assertSame(['root', 'sea_freight'], $r->json('data.missing'));
    }

    public function test_submit_needs_every_form_and_at_least_one_service(): void
    {
        $t = $this->customerToken();
        $id = $this->sendAs($t, 'POST', '/api/v1/customer/shipment-requests', ['entry_path' => 'already_purchased'])->json('data.id');
        $this->sendAs($t, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertStatus(409)->assertJsonPath('code', 'request_incomplete');

        $this->sendAs($t, 'PUT', "/api/v1/customer/shipment-requests/{$id}/services", ['services' => ['sea_freight']]);
        $root = $this->fillForm($t, 'import_already_purchased');
        $this->sendAs($t, 'PUT', "/api/v1/customer/shipment-requests/{$id}/forms", ['submission_id' => $root])->assertOk();
        $this->sendAs($t, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertStatus(409)->assertJsonPath('code', 'request_incomplete');

        // A form for the wrong service, a draft form and a stranger's form are all refused or not enough.
        $this->sendAs($t, 'PUT', "/api/v1/customer/shipment-requests/{$id}/forms", ['submission_id' => $root, 'service' => 'sea_freight'])->assertStatus(422)->assertJsonPath('code', 'form_wrong_service');
        $this->sendAs($t, 'PUT', "/api/v1/customer/shipment-requests/{$id}/forms", ['submission_id' => $this->fillForm($this->customerToken(), 'sea_freight'), 'service' => 'sea_freight'])->assertStatus(404);
        $draft = $this->sendAs($t, 'POST', '/api/v1/customer/services/sea_freight/submissions', ['form_version' => 1, 'answers' => [], 'draft' => true])->json('data.id');
        $this->sendAs($t, 'PUT', "/api/v1/customer/shipment-requests/{$id}/forms", ['submission_id' => $draft, 'service' => 'sea_freight'])->assertOk();
        $this->sendAs($t, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertStatus(409)->assertJsonPath('code', 'request_incomplete');

        $this->sendAs($t, 'POST', "/api/v1/customer/submissions/{$draft}/submit")->assertOk(); // the attached draft may still be completed
        $this->sendAs($t, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');
    }

    public function test_the_full_journey_ends_in_one_shipment_and_moves_no_money(): void
    {
        $this->feeRule('sea_freight', 250_000);
        $this->feeRule('customs_clearance', 75_050);
        $c = $this->customerToken();
        $s = $this->staffToken();
        $id = $this->draftRequest($c, ['sea_freight', 'customs_clearance']);

        $sub = $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk();
        $this->assertSame('in_review', $sub->json('data.status'));
        $this->assertNotEmpty($sub->json('data.reference'));
        $this->assertNull($sub->json('data.quote'), 'a draft quote is internal');

        // Drafts are invisible to the customer in every shape.
        $quote = (string) DB::table('customer_quotes')->where('request_id', $id)->value('id');
        $this->getAs($c, "/api/v1/customer/shipment-requests/{$id}/quotes")->assertOk()->assertJsonCount(0, 'data');
        $this->getAs($c, "/api/v1/customer/quotes/{$quote}")->assertStatus(404)->assertJsonPath('code', 'quote_not_found');
        $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$quote}/accept")->assertStatus(404);

        $draft = $this->getAs($s, "/api/v1/admin/quotes/{$quote}")->assertOk();
        $this->assertSame(325_050, $draft->json('data.total_minor'));
        $this->assertSame(['fee_rule', 'fee_rule'], array_column($draft->json('data.lines'), 'source'));

        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/issue")->assertOk()->assertJsonPath('data.status', 'issued');
        $this->assertSame(1, DB::table('user_notifications')->where('type', 'quote_issued')->count());
        $view = $this->getAs($c, "/api/v1/customer/quotes/{$quote}")->assertOk();
        $this->assertSame('SDG', $view->json('data.currency'));
        $this->assertSame(325_050, $view->json('data.total_minor'));
        $this->assertArrayNotHasKey('source', $view->json('data.lines.0'), 'pricing internals are staff-only');
        $this->getAs($c, "/api/v1/customer/shipment-requests/{$id}")->assertJsonPath('data.status', 'quoted');

        $accepted = $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$quote}/accept")->assertOk();
        $shipmentId = $accepted->json('data.shipment.id');
        $this->assertMatchesRegularExpression('/^PK-[0-9A-Z]{8}$/', $accepted->json('data.shipment.tracking_number'));
        $this->assertSame('accepted', $accepted->json('data.quote.status'));

        $this->assertSame(1, DB::table('shipments')->count());
        $this->assertSame(2, DB::table('charges')->where('shipment_id', $shipmentId)->count());
        $this->assertSame(['proposed'], DB::table('charges')->pluck('status')->unique()->values()->all());
        $this->assertSame(325_050, (int) DB::table('charges')->sum('amount_minor'));
        $this->assertSame(1, DB::table('shipment_status_history')->where('shipment_id', $shipmentId)->count());
        $this->assertSame(['pending', 'pending'], DB::table('shipment_services')->pluck('status')->all());
        $this->assertSame(0, DB::table('shipment_requests')->where('status', '<>', 'accepted')->count());
        // Accepting a quote never touches the wallet (doc 06 §8): no account, ledger entry, payment or approval appears.
        foreach (['wallet_accounts', 'wallet_ledger_entries', 'wallet_deduction_requests', 'payments', 'charge_approvals'] as $t) {
            $this->assertSame(0, DB::table($t)->count(), "accepting a quote must not create {$t} rows");
        }

        // The decision is final.
        $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$quote}/accept")->assertStatus(409)->assertJsonPath('code', 'quote_not_issued');
        $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$quote}/reject")->assertStatus(409);
        $this->assertSame(1, DB::table('shipments')->count());

        // Customer reads: Flutter TrackingRepository.
        $this->getAs($c, '/api/v1/customer/shipments')->assertOk()->assertJsonCount(1, 'data');
        $one = $this->getAs($c, "/api/v1/customer/shipments/{$shipmentId}")->assertOk();
        $this->assertSame(['international_transit'], $one->json('data.next_stages'));
        $this->assertSame(325_050, $one->json('data.total_minor'));

        foreach (['shipments.request.created', 'shipments.request.submitted', 'quotes.quote.issued', 'quotes.quote.accepted', 'shipments.shipment.created'] as $event) {
            $this->assertGreaterThan(0, DB::table('audit_logs')->where('event', $event)->count(), $event);
        }
    }

    public function test_the_customer_can_reject_and_the_request_closes(): void
    {
        $c = $this->customerToken();
        $q = $this->issuedQuote($c, $this->staffToken());
        $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/reject", ['reason' => 'too expensive'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame('rejected', DB::table('shipment_requests')->where('id', $q['request'])->value('status'));
        $this->assertSame(0, DB::table('shipments')->count());
        $this->assertSame('too expensive', DB::table('customer_quote_decisions')->where('quote_id', $q['quote'])->value('reason'));
        $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->assertStatus(409);
    }

    public function test_an_expired_quote_cannot_be_accepted_and_the_command_expires_due_quotes(): void
    {
        $c = $this->customerToken();
        $s = $this->staffToken();
        $q = $this->issuedQuote($c, $s);
        $this->travel(8)->days();

        $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->assertStatus(409)->assertJsonPath('code', 'quote_expired');
        $this->assertSame('expired', DB::table('customer_quotes')->where('id', $q['quote'])->value('status'));
        $this->assertSame('expired', DB::table('shipment_requests')->where('id', $q['request'])->value('status'));
        $this->assertSame(0, DB::table('shipments')->count());

        $this->travelBack();
        $q2 = $this->issuedQuote($c, $s);
        $this->travel(8)->days();
        $this->artisan('portak:quotes:expire')->expectsOutput('Expired quotes: 1')->assertExitCode(0);
        $this->artisan('portak:quotes:expire')->expectsOutput('Expired quotes: 0')->assertExitCode(0);
        $this->assertSame('expired', DB::table('shipment_requests')->where('id', $q2['request'])->value('status'));
    }

    public function test_issuing_needs_complete_lines_and_the_scope_guard_holds(): void
    {
        $c = $this->customerToken();
        $s = $this->staffToken();
        $this->feeRule('sea_freight', 1000); // customs_clearance has NO rule
        $id = $this->draftRequest($c, ['sea_freight', 'customs_clearance']);
        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk();
        $quote = (string) DB::table('customer_quotes')->where('request_id', $id)->value('id');

        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/issue")->assertStatus(409)->assertJsonPath('code', 'quote_incomplete');

        $line = fn (?string $service, int $amount) => ['service' => $service, 'description' => ['en' => 'x', 'ar' => 'س'], 'amount_minor' => $amount];
        $this->sendAs($s, 'PUT', "/api/v1/admin/quotes/{$quote}/lines", ['lines' => [$line('sea_freight', 1000), $line('inland_transport', 5)]])->assertStatus(422)->assertJsonPath('code', 'quote_out_of_scope');
        $this->sendAs($s, 'PUT', "/api/v1/admin/quotes/{$quote}/lines", ['lines' => [$line('sea_freight', -5)]])->assertStatus(422);
        $this->sendAs($s, 'PUT', "/api/v1/admin/quotes/{$quote}/lines", ['lines' => [$line('sea_freight', 1000), $line('customs_clearance', 0)]])->assertOk();
        $issued = $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/issue", ['validity_days' => 3])->assertOk();
        $this->assertSame(1000, $issued->json('data.total_minor'));
        $this->assertSame(['manual', 'manual'], array_column($issued->json('data.lines'), 'source'));

        // Issued = frozen.
        $this->sendAs($s, 'PUT', "/api/v1/admin/quotes/{$quote}/lines", ['lines' => [$line('sea_freight', 1)]])->assertStatus(409)->assertJsonPath('code', 'quote_not_editable');
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/issue")->assertStatus(409);
    }

    public function test_a_new_version_supersedes_the_issued_quote_and_withdraw_returns_to_review(): void
    {
        $c = $this->customerToken();
        $s = $this->staffToken();
        $q = $this->issuedQuote($c, $s);

        $v2 = $this->sendAs($s, 'POST', "/api/v1/admin/shipment-requests/{$q['request']}/quotes")->assertStatus(201);
        $this->assertSame(2, $v2->json('data.version'));
        $this->assertSame('draft', $v2->json('data.status'));
        $this->assertSame('superseded', DB::table('customer_quotes')->where('id', $q['quote'])->value('status'));
        $this->assertSame('in_review', DB::table('shipment_requests')->where('id', $q['request'])->value('status'));
        $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->assertStatus(409)->assertJsonPath('code', 'quote_not_issued');
        $this->assertSame(2, count($v2->json('data.lines')), 'the old lines are copied');

        // A second call returns the same draft.
        $this->sendAs($s, 'POST', "/api/v1/admin/shipment-requests/{$q['request']}/quotes")->assertStatus(201)->assertJsonPath('data.id', $v2->json('data.id'));
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$v2->json('data.id')}/issue", ['validity_days' => 5])->assertOk();
        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$v2->json('data.id')}/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->assertSame('in_review', DB::table('shipment_requests')->where('id', $q['request'])->value('status'));
        $this->getAs($c, "/api/v1/customer/shipment-requests/{$q['request']}/quotes")->assertOk()->assertJsonCount(2, 'data'); // superseded v1 + withdrawn v2, no drafts
    }

    public function test_staff_can_ask_for_more_information_and_the_customer_replaces_a_form(): void
    {
        $this->feeRule('sea_freight', 1000);
        $c = $this->customerToken();
        $s = $this->staffToken();
        $id = $this->draftRequest($c, ['sea_freight']);
        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk();

        // In review everything is locked.
        $this->sendAs($c, 'PUT', "/api/v1/customer/shipment-requests/{$id}/services", ['services' => ['customs_clearance']])->assertStatus(409)->assertJsonPath('code', 'request_not_editable');
        $this->sendAs($c, 'PUT', "/api/v1/customer/shipment-requests/{$id}/forms", ['submission_id' => $this->fillForm($c, 'sea_freight'), 'service' => 'sea_freight'])->assertStatus(409);

        $this->sendAs($s, 'POST', "/api/v1/admin/shipment-requests/{$id}/request-info", ['message' => 'Send the invoice again'])->assertOk()->assertJsonPath('data.status', 'awaiting_customer');
        $this->assertSame(1, DB::table('user_notifications')->where('type', 'request_info_needed')->count());
        $mine = $this->getAs($c, "/api/v1/customer/shipment-requests/{$id}")->assertOk();
        $this->assertSame('Send the invoice again', $mine->json('data.staff_message'));

        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');
        $this->assertNull(DB::table('shipment_requests')->where('id', $id)->value('staff_message'));
        $this->assertSame(1, DB::table('customer_quotes')->where('request_id', $id)->count(), 'the staff draft quote is kept on resubmission');
    }

    public function test_replacing_a_submitted_form_keeps_the_old_one_as_history(): void
    {
        $this->feeRule('sea_freight', 1000);
        $c = $this->customerToken();
        $s = $this->staffToken();
        $id = $this->draftRequest($c, ['sea_freight']);
        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk();
        $this->sendAs($s, 'POST', "/api/v1/admin/shipment-requests/{$id}/request-info", ['message' => 'again'])->assertOk();

        $old = (string) DB::table('shipment_request_forms')->where('request_id', $id)->where('role', 'service')->value('submission_id');
        $new = $this->fillForm($c, 'sea_freight');
        $this->sendAs($c, 'PUT', "/api/v1/customer/shipment-requests/{$id}/forms", ['submission_id' => $new, 'service' => 'sea_freight'])->assertOk();

        $this->assertSame($new, DB::table('shipment_request_forms')->where('request_id', $id)->where('role', 'service')->value('submission_id'));
        $this->assertNull(DB::table('form_submissions')->where('id', $old)->value('subject_id'));
        $this->assertSame('submitted', DB::table('form_submissions')->where('id', $old)->value('status'), 'history is kept');
        $this->assertSame(1, DB::table('form_submission_revisions')->where('submission_id', $old)->count());

        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');
    }

    public function test_a_customer_can_cancel_and_an_open_quote_is_withdrawn(): void
    {
        $c = $this->customerToken();
        $q = $this->issuedQuote($c, $this->staffToken());
        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$q['request']}/cancel", ['reason' => 'changed my mind'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame('withdrawn', DB::table('customer_quotes')->where('id', $q['quote'])->value('status'));
        $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->assertStatus(409);
        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$q['request']}/cancel")->assertStatus(409)->assertJsonPath('code', 'request_not_cancellable');
    }

    public function test_customers_never_see_each_others_requests_quotes_or_shipments(): void
    {
        $a = $this->customerToken();
        $b = $this->customerToken();
        $s = $this->staffToken();
        $q = $this->issuedQuote($a, $s);
        $ship = $this->sendAs($a, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->json('data.shipment.id');

        $this->getAs($b, "/api/v1/customer/shipment-requests/{$q['request']}")->assertStatus(404);
        $this->getAs($b, "/api/v1/customer/quotes/{$q['quote']}")->assertStatus(404);
        $this->getAs($b, "/api/v1/customer/shipment-requests/{$q['request']}/quotes")->assertStatus(404);
        $this->getAs($b, "/api/v1/customer/shipments/{$ship}")->assertStatus(404);
        $this->sendAs($b, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->assertStatus(404);
        $this->sendAs($b, 'POST', "/api/v1/customer/shipment-requests/{$q['request']}/cancel")->assertStatus(404);
        $this->getAs($b, '/api/v1/customer/shipments')->assertOk()->assertJsonCount(0, 'data');
        $this->getAs($b, '/api/v1/customer/shipment-requests')->assertOk()->assertJsonCount(0, 'data');
        // Staff tokens are not customer tokens.
        $this->getAs($s, '/api/v1/customer/shipments')->assertStatus(403);
        $this->getAs($a, '/api/v1/admin/shipments')->assertStatus(403);
    }

    public function test_the_lifecycle_walks_the_applicable_chain_and_refuses_everything_else(): void
    {
        $c = $this->customerToken();
        $s = $this->staffToken();
        $q = $this->issuedQuote($c, $s, ['sea_freight', 'customs_clearance']);
        $ship = (string) $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->json('data.shipment.id');
        $go = fn (string $to, ?string $reason = null) => $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/advance", ['to' => $to] + ($reason === null ? [] : ['reason' => $reason]));

        $go('arrived')->assertStatus(409)->assertJsonPath('code', 'stage_not_applicable'); // no skipping
        $go('procurement')->assertStatus(409)->assertJsonPath('code', 'stage_not_applicable'); // Path 1 only
        $go('delivered')->assertStatus(409)->assertJsonPath('code', 'stage_not_applicable'); // no transport service in scope
        $go('nonsense')->assertStatus(422);

        $go('international_transit')->assertOk()->assertJsonPath('data.status', 'international_transit');
        $this->assertSame(['active', 'pending'], array_column(DB::table('shipment_services as ss')->join('services as s', 's.id', '=', 'ss.service_id')->orderBy('s.sort')->get(['ss.status'])->all(), 'status'));
        $go('arrived')->assertOk();
        // Clearance cannot start before staff assign an eligible customs office (D7-16).
        $go('in_clearance')->assertStatus(409)->assertJsonPath('code', 'clearance_not_assigned');
        $office = $this->organization('customs_office');
        $caseId = (string) DB::table('clearance_cases')->where('shipment_id', $ship)->value('id');
        $this->sendAs($s, 'POST', "/api/v1/admin/clearance-cases/{$caseId}/assign", ['organization_id' => $office->id])->assertStatus(422)->assertJsonPath('code', 'office_not_eligible');
        DB::table('customs_licences')->insert(['organization_id' => $office->id, 'holder_user_id' => $this->customer()->id, 'licence_no' => 'L-1', 'issuing_authority' => 'SCA', 'country_code' => 'SD',
            'valid_from' => now()->subDay()->toDateString(), 'valid_to' => now()->addYear()->toDateString(), 'status' => 'active', 'source' => 'own', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->sendAs($s, 'POST', "/api/v1/admin/clearance-cases/{$caseId}/assign", ['organization_id' => $office->id])->assertOk();
        $go('in_clearance')->assertOk();
        // The customs stages belong to the clearance module: staff cannot set them by hand (D7-04).
        $go('customs_hold', 'x')->assertStatus(409)->assertJsonPath('code', 'stage_managed_by_module');
        $go('customs_released')->assertStatus(409)->assertJsonPath('code', 'stage_managed_by_module');
        app(\App\Modules\Shipments\Services\ShipmentLifecycleService::class)->advanceBySystem(1, $ship, 'customs_released');
        $done = $go('in_warehouse')->assertOk();

        $this->assertSame(['done', 'done'], array_column($done->json('data.services'), 'status'));
        $this->assertSame(['accepted', 'international_transit', 'arrived', 'in_clearance', 'customs_released', 'in_warehouse'], array_column($done->json('data.history'), 'to'));
        $this->assertSame(5, DB::table('user_notifications')->where('type', 'shipment_status_changed')->count());

        // `closed` needs every charge paid or voided (Step 08, D8-19): unpaid charges refuse it.
        $this->assertSame(['closed'], $done->json('data.next_stages'));
        $go('closed')->assertStatus(409)->assertJsonPath('code', 'charges_outstanding');
        $this->assertSame('in_warehouse', DB::table('shipments')->where('id', $ship)->value('status'));
    }

    public function test_the_chain_depends_on_the_services_and_cancel_is_terminal(): void
    {
        $c = $this->customerToken();
        $s = $this->staffToken();
        $q = $this->issuedQuote($c, $s, ['sea_freight', 'shipment_insurance']);
        $ship = (string) $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->json('data.shipment.id');

        $svc = DB::table('shipment_services as ss')->join('services as s', 's.id', '=', 'ss.service_id')->pluck('ss.status', 's.key')->all();
        $this->assertSame('active', $svc['shipment_insurance'], 'an overlay service is active from the start');
        $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/advance", ['to' => 'in_clearance'])->assertStatus(409)->assertJsonPath('code', 'stage_not_applicable');

        $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/cancel")->assertStatus(422);
        $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/cancel", ['reason' => 'customer withdrew'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(['cancelled'], DB::table('shipment_services')->pluck('status')->unique()->values()->all());
        $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/advance", ['to' => 'international_transit'])->assertStatus(409)->assertJsonPath('code', 'shipment_closed');
        $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/cancel", ['reason' => 'again'])->assertStatus(409);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'shipments.shipment.cancelled')->count());
    }

    public function test_permissions_gate_every_staff_action(): void
    {
        $c = $this->customerToken();
        $admin = $this->staffToken();
        $q = $this->issuedQuote($c, $admin);
        $ship = (string) $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->json('data.shipment.id');

        $ops = $this->staffToken('operations');
        $finance = $this->staffToken('finance');
        $support = $this->staffToken('support');

        $this->getAs($ops, '/api/v1/admin/shipment-requests')->assertOk();
        $this->getAs($ops, "/api/v1/admin/quotes/{$q['quote']}")->assertOk();
        $this->sendAs($ops, 'POST', "/api/v1/admin/shipments/{$ship}/advance", ['to' => 'international_transit'])->assertOk();
        $this->sendAs($ops, 'POST', "/api/v1/admin/shipments/{$ship}/cancel", ['reason' => 'x'])->assertStatus(403);
        $this->sendAs($ops, 'POST', '/api/v1/admin/fee-rules', ['service' => 'sea_freight', 'country' => 'SD', 'currency' => 'SDG', 'amount_minor' => 5, 'label' => ['en' => 'x']])->assertStatus(403);
        $this->getAs($ops, '/api/v1/admin/fee-rules')->assertOk();

        $this->getAs($finance, '/api/v1/admin/shipments')->assertOk();
        $this->getAs($finance, '/api/v1/admin/fee-rules')->assertOk();
        $this->sendAs($finance, 'POST', "/api/v1/admin/shipments/{$ship}/advance", ['to' => 'arrived'])->assertStatus(403);
        $this->sendAs($finance, 'POST', "/api/v1/admin/shipment-requests/{$q['request']}/quotes")->assertStatus(403);

        foreach (['/shipment-requests', '/shipments', '/fee-rules', "/quotes/{$q['quote']}"] as $uri) {
            $this->getAs($support, '/api/v1/admin'.$uri)->assertStatus(403);
        }
        $this->sendAs($this->staffToken('admin'), 'POST', "/api/v1/admin/shipments/{$ship}/cancel", ['reason' => 'x'])->assertOk();
    }

    public function test_fee_rules_are_managed_validated_and_never_overlap(): void
    {
        $s = $this->staffToken();
        $body = ['service' => 'sea_freight', 'country' => 'SD', 'currency' => 'SDG', 'amount_minor' => 5000, 'label' => ['en' => 'Sea', 'ar' => 'بحري']];
        $first = $this->sendAs($s, 'POST', '/api/v1/admin/fee-rules', $body + ['valid_from' => '2027-01-01', 'valid_to' => '2027-06-30'])->assertStatus(201);
        $this->assertSame(5000, $first->json('data.amount_minor'));

        $this->sendAs($s, 'POST', '/api/v1/admin/fee-rules', $body + ['valid_from' => '2027-06-01'])->assertStatus(409)->assertJsonPath('code', 'fee_rule_overlap');
        $second = $this->sendAs($s, 'POST', '/api/v1/admin/fee-rules', $body + ['valid_from' => '2027-07-01'])->assertStatus(201);
        $this->sendAs($s, 'PATCH', '/api/v1/admin/fee-rules/'.$second->json('data.id'), ['valid_from' => '2027-06-30'])->assertStatus(409);
        $this->sendAs($s, 'PATCH', '/api/v1/admin/fee-rules/'.$second->json('data.id'), ['amount_minor' => 6000])->assertOk()->assertJsonPath('data.amount_minor', 6000);

        $this->sendAs($s, 'POST', '/api/v1/admin/fee-rules/'.$first->json('data.id').'/status', ['status' => 'inactive'])->assertOk();
        $this->sendAs($s, 'POST', '/api/v1/admin/fee-rules', $body + ['valid_from' => '2027-02-01', 'valid_to' => '2027-03-01'])->assertStatus(201);
        $this->sendAs($s, 'POST', '/api/v1/admin/fee-rules/'.$first->json('data.id').'/status', ['status' => 'active'])->assertStatus(409);

        $this->sendAs($s, 'POST', '/api/v1/admin/fee-rules', ['amount_minor' => 0] + $body)->assertStatus(422);
        $this->sendAs($s, 'POST', '/api/v1/admin/fee-rules', ['currency' => 'XXX'] + $body)->assertStatus(422);
        $this->sendAs($s, 'POST', '/api/v1/admin/fee-rules', ['service' => 'import_already_purchased'] + $body)->assertStatus(404); // a request type has no fee
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'quotes.fee_rule.status_changed')->count());
        $this->getAs($s, '/api/v1/admin/fee-rules?service=sea_freight&status=active')->assertOk();
    }

    public function test_a_rule_change_never_touches_an_issued_quote(): void
    {
        $c = $this->customerToken();
        $s = $this->staffToken();
        $this->feeRule('sea_freight', 1000);
        $q = $this->issuedQuote($c, $s, ['sea_freight']);
        $rule = DB::table('fee_rules')->value('id');
        $this->sendAs($s, 'PATCH', "/api/v1/admin/fee-rules/{$rule}", ['amount_minor' => 9999])->assertOk();
        $this->assertSame(1000, (int) DB::table('customer_quotes')->where('id', $q['quote'])->value('total_minor'));
        $this->assertSame(1000, (int) $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->json('data.quote.total_minor'));
    }

    public function test_auto_issue_publishes_a_complete_quote_at_once_and_leaves_an_incomplete_one_for_staff(): void
    {
        config(['portak_shipments.quote.auto_issue' => true]);
        $c = $this->customerToken();
        $this->feeRule('sea_freight', 1000);
        $id = $this->draftRequest($c, ['sea_freight']);
        $r = $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk();
        $this->assertSame('quoted', $r->json('data.status'));
        $this->assertSame('issued', $r->json('data.quote.status'));

        $id2 = $this->draftRequest($c, ['customs_clearance']); // no rule: incomplete
        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$id2}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');
    }

    public function test_staff_can_reject_a_request_in_review(): void
    {
        $this->feeRule('sea_freight', 1000);
        $c = $this->customerToken();
        $id = $this->draftRequest($c, ['sea_freight']);
        $this->sendAs($c, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk();
        $this->sendAs($this->staffToken('operations'), 'POST', "/api/v1/admin/shipment-requests/{$id}/reject", ['reason' => 'cannot serve'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame('withdrawn', DB::table('customer_quotes')->where('request_id', $id)->value('status'));
        $this->sendAs($this->staffToken('operations'), 'POST', "/api/v1/admin/shipment-requests/{$id}/reject", ['reason' => 'again'])->assertStatus(409);
    }

    public function test_money_is_always_an_integer_in_minor_units(): void
    {
        $c = $this->customerToken();
        $q = $this->issuedQuote($c, $this->staffToken());
        $view = $this->getAs($c, "/api/v1/customer/quotes/{$q['quote']}")->assertOk();
        $this->assertIsInt($view->json('data.total_minor'));
        $this->assertIsInt($view->json('data.lines.0.amount_minor'));
        $this->assertSame(200_000, $view->json('data.total_minor'));
        $this->assertSame(2, (int) DB::table('currencies')->where('code', 'SDG')->value('minor_unit_digits'));
    }
}
