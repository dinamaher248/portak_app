<?php

declare(strict_types=1);

namespace Tests\Feature\Wallet;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsShipments;
use Tests\Support\RunsLogisticsJourney;
use Tests\Support\RunsMoneyFlow;

/** Step 08: wallet, charges, payments, refunds and settlements through the HTTP API (owner role; SQLite or PostgreSQL). */
final class WalletFlowTest extends AuthzTestCase
{
    use BuildsShipments;
    use RunsLogisticsJourney;
    use RunsMoneyFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->liveCatalogue();
    }

    public function test_the_whole_money_journey(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // the flow asks for more codes per minute than a person would
        $p = $this->logisticsParties();
        $customer = $this->customer();
        $t = $this->tokens($p, $customer);
        $this->journey($p, $t['c'], $t['s'], $t['x'], fn (string $ship, string $trip) => $this->moneyFlow($p, $customer, $t, $ship, $trip));
    }

    public function test_cancelling_voids_unpaid_charges_and_cancels_live_deduction_requests(): void
    {
        $customer = $this->customer();
        $c = $this->customerToken($customer);
        $s = $this->staffToken();
        $q = $this->issuedQuote($c, $s, ['sea_freight']);
        $ship = (string) $this->sendAs($c, 'POST', "/api/v1/customer/quotes/{$q['quote']}/accept")->assertOk()->json('data.shipment.id');
        $charge = (string) DB::table('charges')->where('shipment_id', $ship)->value('id');
        $this->sendAs($c, 'POST', "/api/v1/customer/charges/{$charge}/approve")->assertOk();
        $req = (string) $this->sendAs($c, 'POST', "/api/v1/customer/charges/{$charge}/pay")->assertStatus(201)->json('data.id');

        $this->sendAs($s, 'POST', "/api/v1/admin/shipments/{$ship}/cancel", ['reason' => 'customer withdrew'])->assertOk();
        $this->assertSame('void', DB::table('charges')->where('id', $charge)->value('status'));
        $this->assertSame('cancelled', DB::table('wallet_deduction_requests')->where('id', $req)->value('status'));
        $this->sendAs($c, 'POST', "/api/v1/customer/charges/{$charge}/pay")->assertStatus(409)->assertJsonPath('code', 'charge_not_approved');
        $this->sendAs($c, 'POST', "/api/v1/customer/charges/{$charge}/approve")->assertStatus(409)->assertJsonPath('code', 'charge_not_proposed');
    }

    public function test_code_requests_and_approvals_are_rate_limited(): void
    {
        $customer = $this->customer();
        $c = $this->customerToken($customer);
        $id = (string) \Illuminate\Support\Str::uuid();
        for ($i = 0; $i < 5; $i++) {
            $this->sendAs($c, 'POST', "/api/v1/customer/wallet/deduction-requests/{$id}/otp")->assertStatus(404);
        }
        $this->sendAs($c, 'POST', "/api/v1/customer/wallet/deduction-requests/{$id}/otp")->assertStatus(429);
    }

    public function test_money_endpoints_are_closed_to_the_wrong_audience_and_the_wallet_is_private(): void
    {
        $a = $this->customer();
        $b = $this->customer();
        $ta = $this->customerToken($a);
        $tb = $this->customerToken($b);
        $s = $this->staffToken('finance');
        $this->getAs($ta, '/api/v1/customer/wallet')->assertOk()->assertJsonPath('data.accounts.0.currency', 'SDG')->assertJsonPath('data.accounts.0.balance_minor', 0);
        $this->getAs($s, '/api/v1/customer/wallet')->assertStatus(403);
        $this->getAs($ta, '/api/v1/admin/wallets')->assertStatus(403);
        $this->getAs($ta, '/api/v1/admin/finance/summary')->assertStatus(403);
        $this->getAs($ta, '/api/v1/customer/wallet/deduction-requests/'.\Illuminate\Support\Str::uuid())->assertStatus(404);

        $dep = (string) $this->sendAs($s, 'POST', '/api/v1/admin/finance/deposits', ['customer_id' => $a->id, 'currency' => 'SDG', 'amount_minor' => 500, 'method' => 'cash'])->assertStatus(201)->json('data.id');
        $this->sendAs($this->staffToken('finance'), 'POST', "/api/v1/admin/finance/deposits/{$dep}/approve")->assertOk();
        $this->assertSame(500, $this->getAs($ta, '/api/v1/customer/wallet')->json('data.accounts.0.balance_minor'));
        $this->assertSame(0, $this->getAs($tb, '/api/v1/customer/wallet')->json('data.accounts.0.balance_minor'));
        $this->assertCount(1, $this->getAs($ta, '/api/v1/customer/wallet/ledger')->json('data.entries'));
        $this->assertCount(0, $this->getAs($tb, '/api/v1/customer/wallet/ledger')->json('data.entries'));
        $acc = (int) $this->getAs($s, '/api/v1/admin/wallets?user_id='.$a->id)->assertOk()->json('data.accounts.0.id');
        $this->assertCount(1, $this->getAs($s, "/api/v1/admin/wallets/{$acc}/ledger")->assertOk()->json('data.entries'));
        $this->assertSame(0, DB::table('wallet_ledger_entries')->where('kind', 'deduction')->count());
    }

    /** @param array<string, mixed> $p @return array<string, string> */
    private function tokens(array $p, \App\Models\User $customer): array
    {
        return [
            'c' => $this->customerToken($customer), 'x' => $this->customerToken(), 's' => $this->staffToken(), 'f1' => $this->staffToken('finance'), 'f2' => $this->staffToken('finance'),
            'ops' => $this->staffToken('operations'), 'owner' => $this->loginAs($p['owner'], 'transport_portal'), 'otherOwner' => $this->loginAs($p['otherOwner'], 'transport_portal'),
        ];
    }
}
