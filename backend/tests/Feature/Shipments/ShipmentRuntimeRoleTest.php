<?php

declare(strict_types=1);

namespace Tests\Feature\Shipments;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsShipments;
use Tests\Support\InteractsWithRuntimeRole;

/** Step 06 / D3-07: the whole journey while the connection is the restricted runtime role (RLS really enforced). */
final class ShipmentRuntimeRoleTest extends AuthzTestCase
{
    use BuildsShipments;
    use InteractsWithRuntimeRole;

    public function test_request_quote_acceptance_and_lifecycle_work_under_row_level_security(): void
    {
        $this->requirePostgres();
        $this->liveCatalogue(['sea_freight', 'customs_clearance']);
        $this->feeRule('sea_freight', 100_000);
        $this->feeRule('customs_clearance', 50_000);
        $alice = $this->customer();
        $bob = $this->customer();
        $admin = $this->staff([], 'admin');
        $this->bindFakeVerifier();
        $this->useRuntimeRole();

        $a = $this->loginAs($alice, 'customer_app');
        $b = $this->loginAs($bob, 'customer_app');
        $s = $this->loginAs($admin, 'staff_dashboard');

        $id = $this->draftRequest($a, ['sea_freight', 'customs_clearance']);
        $this->sendAs($a, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');
        $this->getAs($b, "/api/v1/customer/shipment-requests/{$id}")->assertStatus(404);

        $staffView = $this->getAs($s, "/api/v1/admin/shipment-requests/{$id}")->assertOk();
        $quote = (string) $staffView->json('data.quotes.0.id');
        $this->assertSame(150_000, $staffView->json('data.quotes.0.total_minor'));
        $this->getAs($a, "/api/v1/customer/quotes/{$quote}")->assertStatus(404); // draft: hidden by the API

        $this->sendAs($s, 'POST', "/api/v1/admin/quotes/{$quote}/issue")->assertOk();
        $this->getAs($b, "/api/v1/customer/quotes/{$quote}")->assertStatus(404);
        $this->sendAs($b, 'POST', "/api/v1/customer/quotes/{$quote}/accept")->assertStatus(404);

        $ship = (string) $this->sendAs($a, 'POST', "/api/v1/customer/quotes/{$quote}/accept")->assertOk()->json('data.shipment.id');
        $this->getAs($b, "/api/v1/customer/shipments/{$ship}")->assertStatus(404);
        $this->getAs($a, "/api/v1/customer/shipments/{$ship}")->assertOk()->assertJsonCount(2, 'data.charges');

        $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/advance", ['to' => 'international_transit'])->assertOk();
        $types = collect($this->getAs($a, '/api/v1/notifications')->assertOk()->json('data'))->pluck('type')->all();
        $this->assertContains('shipment_status_changed', $types);
        $this->assertContains('quote_issued', $types);

        // Expiry command runs on the system connection and sees every tenant.
        $this->artisan('portak:quotes:expire')->assertExitCode(0);
        $this->assertSame(1, DB::table('shipments')->count());
    }
}
