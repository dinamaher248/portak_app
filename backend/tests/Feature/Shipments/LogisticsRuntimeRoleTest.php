<?php

declare(strict_types=1);

namespace Tests\Feature\Shipments;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsShipments;
use Tests\Support\InteractsWithRuntimeRole;
use Tests\Support\RunsLogisticsJourney;

/** Step 07 / D3-07: the whole clearance + transport journey while the connection is the restricted runtime role. */
final class LogisticsRuntimeRoleTest extends AuthzTestCase
{
    use BuildsShipments;
    use InteractsWithRuntimeRole;
    use RunsLogisticsJourney;

    public function test_clearance_and_transport_work_under_row_level_security(): void
    {
        $this->requirePostgres();
        $this->liveCatalogue();
        foreach (['sea_freight', 'customs_clearance', 'inland_transport'] as $service) {
            $this->feeRule($service, 100_000);
        }
        $p = $this->logisticsParties();
        $customer = $this->customer();
        $stranger = $this->customer();
        $admin = $this->staff([], 'admin');
        $this->bindFakeVerifier();
        $this->useRuntimeRole();

        $c = $this->loginAs($customer, 'customer_app');
        $x = $this->loginAs($stranger, 'customer_app');
        $s = $this->loginAs($admin, 'staff_dashboard');
        $this->journey($p, $c, $s, $x);

        // The expiry command runs on the system connection and sees every tenant.
        $this->artisan('portak:transport:expire')->assertExitCode(0);
        $this->assertSame(1, DB::table('transport_jobs')->count());
    }
}
