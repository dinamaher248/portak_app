<?php

declare(strict_types=1);

namespace Tests\Feature\Rls;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsShipments;
use Tests\Support\InteractsWithRuntimeRole;
use Tests\Support\RunsLogisticsJourney;
use Tests\Support\RunsMoneyFlow;

/**
 * Step 10 (F-04): object-level authorisation sweep. After a full journey (request, quote, shipment, clearance case, trip,
 * charges, wallet deduction, files, notifications) EVERY route of the customer, transport, broker and driver audiences that
 * takes a record id is called with the real id by an unrelated user of the SAME audience, under the restricted runtime role.
 * The answer must be 403/404 (or 422 when the body is rejected first): never 2xx, and never 409, because a state error would
 * reveal that the record exists. The route list is read from the router, so a new route is swept automatically.
 */
final class CrossTenantSweepTest extends AuthzTestCase
{
    use BuildsShipments;
    use InteractsWithRuntimeRole;
    use RunsLogisticsJourney;
    use RunsMoneyFlow;

    public function test_a_stranger_of_the_same_audience_can_reach_no_record_by_id(): void
    {
        $this->requirePostgres();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->liveCatalogue();
        foreach (['sea_freight', 'customs_clearance', 'inland_transport'] as $service) {
            $this->feeRule($service, 100_000);
        }
        $p = $this->logisticsParties();
        $customer = $this->customer();
        $users = ['stranger' => $this->customer(), 'admin' => $this->staff([], 'admin'), 'f1' => $this->staff([], 'finance'), 'f2' => $this->staff([], 'finance'), 'ops' => $this->staff([], 'operations')];
        $otherOffice = $this->organization('customs_office', 'active', 'Other Office');
        $otherBroker = $this->grant(User::factory()->create(), 'customs_broker', $otherOffice);
        $thirdCompany = $this->organization('transport_company', 'active', 'Third Trucks');
        $thirdOwner = $this->grant(User::factory()->create(), 'transport_owner', $thirdCompany);
        $otherDriver = $this->grant(User::factory()->create(), 'driver', $p['otherCompany']);
        $this->bindFakeVerifier();
        $this->useRuntimeRole();

        $t = [
            'c' => $this->loginAs($customer, 'customer_app'), 'x' => $this->loginAs($users['stranger'], 'customer_app'), 's' => $this->loginAs($users['admin'], 'staff_dashboard'),
            'f1' => $this->loginAs($users['f1'], 'staff_dashboard'), 'f2' => $this->loginAs($users['f2'], 'staff_dashboard'), 'ops' => $this->loginAs($users['ops'], 'staff_dashboard'),
            'owner' => $this->loginAs($p['owner'], 'transport_portal'), 'otherOwner' => $this->loginAs($p['otherOwner'], 'transport_portal'),
        ];
        $strangers = [
            'customer' => $t['x'], 'transport' => $this->loginAs($thirdOwner, 'transport_portal'), // a company that never received an offer: the other company legitimately has one
            'broker' => $this->loginAs($otherBroker, 'broker_app'), 'driver' => $this->loginAs($otherDriver, 'driver_app'),
        ];
        $brokerToken = $this->loginAs($p['broker'], 'broker_app');
        $driverToken = $this->loginAs($p['driverUser'], 'driver_app');

        $this->journey($p, $t['c'], $t['s'], $t['x'], function (string $ship, string $trip) use ($p, $customer, $t, $strangers, $brokerToken, $driverToken): void {
            $this->moneyFlow($p, $customer, $t, $ship, $trip);
            $api = '/api/v1';
            $first = fn (string $token, string $uri, string $path = 'data.0.id'): string => (string) $this->getAs($token, $api.$uri)->assertOk()->json($path);

            $requestId = $first($t['c'], '/customer/shipment-requests', 'data.0.id');
            $ids = [
                'customer/shipment-requests' => $requestId,
                'customer/quotes' => $first($t['c'], "/customer/shipment-requests/{$requestId}/quotes", 'data.0.id'),
                'customer/shipments' => $ship,
                'customer/charges' => $first($t['c'], '/customer/charges', 'data.charges.0.id'),
                'customer/submissions' => $first($t['c'], '/customer/submissions', 'data.0.id'),
                'customer/wallet/deduction-requests' => $first($t['c'], '/customer/wallet/deduction-requests', 'data.requests.0.id'),
                'files' => $first($t['c'], '/customer/shipments/'.$ship.'/clearance', 'data.documents.0.file_id'),
                'notifications' => $first($t['c'], '/notifications', 'data.0.id'),
                'transport/jobs' => $first($t['owner'], '/transport/jobs', 'data.0.id'),
                'transport/settlements' => (string) Str::uuid(),
                'broker/cases' => $first($brokerToken, '/broker/cases', 'data.0.id'),
                'driver/trips' => $first($driverToken, '/driver/trips', 'data.0.id'),
            ];
            foreach ($ids as $k => $v) {
                $this->assertNotSame('', $v, "sweep id for {$k} is missing: the journey no longer produces it");
            }
            $audienceOf = ['customer' => 'customer', 'files' => 'customer', 'notifications' => 'customer', 'transport' => 'transport', 'broker' => 'broker', 'driver' => 'driver'];

            $swept = 0;
            $leaks = [];
            foreach (Route::getRoutes() as $route) {
                if (! str_starts_with($route->uri(), 'api/v1/') || ! str_contains($route->uri(), '{')) {
                    continue;
                }
                $uri = substr($route->uri(), strlen('api/v1/'));
                $prefix = null;
                foreach (array_keys($ids) as $candidate) {
                    if (str_starts_with($uri, $candidate.'/{') && ($prefix === null || strlen($candidate) > strlen($prefix))) {
                        $prefix = $candidate;
                    }
                }
                if ($prefix === null) {
                    continue;
                }
                $first = true;
                $path = preg_replace_callback('/\{[^}]+\}/', function () use (&$first, $ids, $prefix): string {
                    $value = $first ? $ids[$prefix] : (string) Str::uuid();
                    $first = false;

                    return $value;
                }, $uri);
                $token = $strangers[$audienceOf[explode('/', $prefix)[0]]];
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $status = $this->sendAs($token, $method, $api.'/'.$path, [], $method === 'POST' && str_contains($path, 'deduction-requests') ? ['Idempotency-Key' => 'sweep-key-0001'] : [])->getStatusCode();
                    $swept++;
                    if (! in_array($status, [403, 404, 422], true)) {
                        $leaks[] = "{$method} /{$path} => {$status}";
                    }
                }
            }

            $this->assertGreaterThan(40, $swept, 'the sweep must actually cover the id routes');
            $this->assertSame([], $leaks, 'a stranger got something other than 403/404/422');
        });
    }
}
