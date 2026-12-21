<?php

declare(strict_types=1);

namespace Tests\Feature\Performance;

use App\Modules\Shipments\Services\ShipmentLifecycleService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsShipments;
use Tests\Support\RunsLogisticsJourney;
use Tests\Support\RunsMoneyFlow;

/**
 * Step 10 item 4: the staff/customer shipment lists used to build one full document per row (~8 queries each, 424
 * statements for 50 rows). showMany() must return EXACTLY what show() returns, with a fixed number of queries.
 */
final class ShipmentListBatchingTest extends AuthzTestCase
{
    use BuildsShipments;
    use RunsLogisticsJourney;
    use RunsMoneyFlow;

    public function test_show_many_equals_show_for_each_id_and_uses_a_constant_number_of_queries(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->liveCatalogue();
        foreach (['sea_freight', 'customs_clearance', 'inland_transport'] as $service) {
            $this->feeRule($service, 100_000);
        }
        $p = $this->logisticsParties();
        $customer = $this->customer();
        $stranger = $this->customer();
        $this->bindFakeVerifier();
        $t = ['c' => $this->loginAs($customer, 'customer_app'), 's' => $this->loginAs($this->staff([], 'admin'), 'staff_dashboard'), 'x' => $this->loginAs($stranger, 'customer_app')];

        $this->journey($p, $t['c'], $t['s'], $t['x'], function (string $ship) use ($t): void {
            $lifecycle = app(ShipmentLifecycleService::class);
            $ids = [$ship, '00000000-0000-4000-8000-000000000000'];
            $expected = [$lifecycle->show($ship)];

            DB::flushQueryLog();
            DB::enableQueryLog();
            $batched = $lifecycle->showMany($ids);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            $this->assertSame($expected, $batched, 'showMany must produce the same document as show()');
            $this->assertLessThanOrEqual(4, $queries, 'showMany must not query per shipment');
            $this->assertSame([], $lifecycle->showMany([]));

            $list = $this->getAs($t['s'], '/api/v1/admin/shipments')->assertOk()->json('data');
            $this->assertSame($ship, $list[0]['id']);
            $this->assertSame($expected[0], $list[0]);
            $mine = $this->getAs($t['c'], '/api/v1/customer/shipments')->assertOk()->json('data');
            $this->assertSame($expected[0], $mine[0]);
        });
    }

    public function test_the_step_10_indexes_exist_on_postgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('pg_indexes is Postgres-only.');
        }
        foreach (['charges_created_at_id_index', 'charges_status_created_at_id_index', 'shipments_organization_id_created_at_index', 'shipment_requests_organization_id_created_at_index'] as $name) {
            $this->assertNotNull(DB::selectOne('select indexname from pg_indexes where indexname = ?', [$name]), "missing index {$name}");
        }
    }
}
