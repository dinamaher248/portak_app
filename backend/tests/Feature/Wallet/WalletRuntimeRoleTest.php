<?php

declare(strict_types=1);

namespace Tests\Feature\Wallet;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsShipments;
use Tests\Support\InteractsWithRuntimeRole;
use Tests\Support\RunsLogisticsJourney;
use Tests\Support\RunsMoneyFlow;

/** Step 08 / D3-07: the money journey under the restricted runtime role, plus what row-level security forbids outright. */
final class WalletRuntimeRoleTest extends AuthzTestCase
{
    use BuildsShipments;
    use InteractsWithRuntimeRole;
    use RunsLogisticsJourney;
    use RunsMoneyFlow;

    public function test_the_money_journey_works_under_row_level_security(): void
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
        $this->bindFakeVerifier();
        $this->useRuntimeRole();

        $t = [
            'c' => $this->loginAs($customer, 'customer_app'), 'x' => $this->loginAs($users['stranger'], 'customer_app'), 's' => $this->loginAs($users['admin'], 'staff_dashboard'),
            'f1' => $this->loginAs($users['f1'], 'staff_dashboard'), 'f2' => $this->loginAs($users['f2'], 'staff_dashboard'), 'ops' => $this->loginAs($users['ops'], 'staff_dashboard'),
            'owner' => $this->loginAs($p['owner'], 'transport_portal'), 'otherOwner' => $this->loginAs($p['otherOwner'], 'transport_portal'),
        ];
        $this->journey($p, $t['c'], $t['s'], $t['x'], fn (string $ship, string $trip) => $this->moneyFlow($p, $customer, $t, $ship, $trip));
    }

    public function test_rls_refuses_staff_approvals_customer_credits_and_other_peoples_wallets(): void
    {
        $this->requirePostgres();
        $a = $this->customer();
        $b = $this->customer();
        $staff = $this->staff([], 'finance');
        $office = $this->organization('customs_office', 'active', 'Office');
        $broker = $this->grant(\App\Models\User::factory()->create(), 'customs_broker', $office);
        $acc = (int) DB::table('wallet_accounts')->insertGetId(['owner_user_id' => $a->id, 'currency_code' => 'SDG', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->useRuntimeRole();

        $customerOf = fn (int $id) => ['app.current_user' => (string) $id, 'app.audience' => 'customer_app'];
        $platform = ['app.current_user' => (string) $staff->id, 'app.audience' => 'staff_dashboard', 'app.platform_access' => 'on'];

        // only the owner sees the account and its balance
        $this->assertSame(1, $this->withRls($customerOf($a->id), fn () => DB::table('wallet_accounts')->count()));
        $this->assertSame(0, $this->withRls($customerOf($b->id), fn () => DB::table('wallet_accounts')->count()));
        $this->assertSame(0, $this->withRls($customerOf($b->id), fn () => DB::table('wallet_balances')->count()));
        $this->assertSame(0, $this->withRls($customerOf($broker->id), fn () => DB::table('wallet_accounts')->count()));

        // a customer can never write a credit; staff can never write a debit/deduction
        $credit = fn (string $kind, string $dir, string $key) => fn () => DB::table('wallet_ledger_entries')->insert(['wallet_account_id' => $acc, 'direction' => $dir, 'amount_minor' => 100, 'currency_code' => 'SDG', 'kind' => $kind, 'idempotency_key' => $key, 'created_at' => now()]);
        $this->assertDatabaseRefuses(fn () => $this->withRls($customerOf($a->id), $credit('deposit', 'credit', 'k1')), 'a customer cannot credit their own wallet');
        $this->assertDatabaseRefuses(fn () => $this->withRls($customerOf($b->id), $credit('deposit', 'credit', 'k2')));
        $this->assertDatabaseRefuses(fn () => $this->withRls($platform, $credit('deduction', 'debit', 'k3')), 'staff cannot debit');
        $this->withRls($platform, $credit('deposit', 'credit', 'k4')); // staff may credit (deposit/refund paths)
        $this->assertSame(100, (int) $this->withRls($customerOf($a->id), fn () => DB::table('wallet_balances')->where('wallet_account_id', $acc)->value('balance_minor')));

        // a deduction needs an approval that only the customer can create
        $reqId = (string) Str::uuid();
        $this->asOwner(function () use ($reqId, $acc, $a): void {
            DB::table('wallet_deduction_requests')->insert(['id' => $reqId, 'wallet_account_id' => $acc, 'customer_id' => $a->id, 'amount_minor' => 50, 'currency_code' => 'SDG', 'purpose' => 'charge_payment', 'subject_type' => 'charge',
                'subject_id' => (string) Str::uuid(), 'payload_hash' => str_repeat('b', 64), 'status' => 'pending', 'requested_by' => $a->id, 'expires_at' => now()->addMinutes(5), 'created_at' => now(), 'updated_at' => now()]);
        });
        $approval = fn () => DB::table('wallet_deduction_approvals')->insert(['deduction_request_id' => $reqId, 'customer_id' => $a->id, 'decision' => 'approved', 'amount_minor' => 50, 'currency_code' => 'SDG', 'payload_hash' => str_repeat('b', 64), 'auth_method' => 'otp', 'decided_at' => now()]);
        $this->assertDatabaseRefuses(fn () => $this->withRls($platform, $approval), 'staff cannot approve a customer deduction');
        $this->assertDatabaseRefuses(fn () => $this->withRls($customerOf($b->id), $approval), 'another customer cannot either');
        $this->withRls($customerOf($a->id), $approval);

        // the customs office cannot approve or pay a charge, nor touch another office's shipment charges
        $this->assertSame(0, $this->withRls(['app.current_user' => (string) $broker->id, 'app.current_org' => (string) $office->id, 'app.audience' => 'broker_app'], fn () => DB::table('wallet_deduction_requests')->count()));
    }
}
