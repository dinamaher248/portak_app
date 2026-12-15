<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Step 08: the whole money tail of the journey through the HTTP API — fee approval, deposit (maker-checker), payment by a
 * two-step OTP-approved deduction (reject, expiry, insufficient funds, replay), closing, refund, and transport settlement.
 * Everything is asserted through the API so it is valid both as the owner role and as the restricted runtime role.
 */
trait RunsMoneyFlow
{
    /**
     * @param  array<string, mixed>  $p  logisticsParties()
     * @param  array{c: string, s: string, x: string, f1: string, f2: string, ops: string, owner: string, otherOwner: string}  $t  tokens
     */
    protected function moneyFlow(array $p, User $customer, array $t, string $ship, string $trip): void
    {
        $c = $t['c'];
        $api = '/api/v1';
        $charges = $this->getAs($c, "{$api}/customer/charges?shipment_id={$ship}")->assertOk()->json('data.charges');
        $live = array_values(array_filter($charges, fn (array $x): bool => $x['status'] !== 'void'));
        $this->assertCount(4, $live);
        $duties = array_values(array_filter($live, fn (array $x): bool => $x['source'] === 'customs_duties'));
        $this->assertCount(1, $duties);
        $this->assertSame(125_000, $duties[0]['amount_minor']);
        $total = array_sum(array_column($live, 'amount_minor'));
        $this->assertSame(425_000, $total);
        [$A, $B, $C, $D] = array_merge([$duties[0]['id']], array_values(array_map(fn (array $x): string => $x['id'], array_filter($live, fn (array $x): bool => $x['source'] === 'quote_line'))));

        // Fee approval first; nobody else can approve; a stranger sees nothing.
        $this->sendAs($c, 'POST', "{$api}/customer/charges/{$A}/pay")->assertStatus(409)->assertJsonPath('code', 'charge_not_approved');
        $this->sendAs($t['x'], 'POST', "{$api}/customer/charges/{$A}/approve")->assertStatus(404);
        $this->sendAs($t['x'], 'POST', "{$api}/customer/charges/{$A}/pay")->assertStatus(404);
        foreach ([$A, $B, $C, $D] as $id) {
            $this->sendAs($c, 'POST', "{$api}/customer/charges/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        }
        $this->sendAs($c, 'POST', "{$api}/customer/charges/{$A}/approve")->assertOk()->assertJsonPath('data.status', 'approved'); // idempotent
        $this->assertSame(0, (int) $this->getAs($c, "{$api}/customer/wallet")->json('data.accounts.0.balance_minor')); // approving a fee moves no money
        $this->sendAs($t['s'], 'POST', "{$api}/admin/shipments/{$ship}/advance", ['to' => 'closed'])->assertStatus(409)->assertJsonPath('code', 'charges_outstanding');

        // Deposit: finance records, ANOTHER finance user approves; operations has no wallet permissions.
        $this->sendAs($t['ops'], 'POST', "{$api}/admin/finance/deposits", ['customer_id' => $customer->id, 'currency' => 'SDG', 'amount_minor' => 1, 'method' => 'cash'])->assertStatus(403);
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/deposits", ['customer_id' => $customer->id, 'currency' => 'SDG', 'amount_minor' => 5, 'method' => 'card'])->assertStatus(422)->assertJsonPath('code', 'method_unavailable');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/deposits", ['customer_id' => $customer->id, 'currency' => 'USD', 'amount_minor' => 5, 'method' => 'cash'])->assertStatus(422)->assertJsonPath('code', 'currency_unavailable');
        $dep = (string) $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/deposits", ['customer_id' => $customer->id, 'currency' => 'SDG', 'amount_minor' => 424_000, 'method' => 'bank_transfer', 'external_reference' => 'TRX-1'])
            ->assertStatus(201)->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/deposits", ['customer_id' => $customer->id, 'currency' => 'SDG', 'amount_minor' => 1, 'method' => 'bank_transfer', 'external_reference' => 'TRX-1'])->assertStatus(409)->assertJsonPath('code', 'deposit_reference_exists');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/deposits/{$dep}/approve")->assertStatus(403)->assertJsonPath('code', 'maker_checker_violation');
        $this->assertSame(0, (int) $this->getAs($c, "{$api}/customer/wallet")->json('data.accounts.0.balance_minor'));
        $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/deposits/{$dep}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/deposits/{$dep}/approve")->assertStatus(409)->assertJsonPath('code', 'request_already_decided');
        $this->assertSame(424_000, (int) $this->getAs($c, "{$api}/customer/wallet")->json('data.accounts.0.balance_minor'));

        $pay = fn (string $charge) => $this->sendAs($c, 'POST', "{$api}/customer/charges/{$charge}/pay");
        $otp = function (string $req) use ($c, $api, $customer): string {
            $this->sendAs($c, 'POST', "{$api}/customer/wallet/deduction-requests/{$req}/otp")->assertStatus(202)->assertJsonPath('data.channel', 'phone');
            $code = $this->sender->lastCode((string) $customer->phone);
            $this->assertNotNull($code);

            return $code;
        };
        $approve = fn (string $req, string $hash, string $code, ?string $key) => $this->sendAs($c, 'POST', "{$api}/customer/wallet/deduction-requests/{$req}/approve",
            ['auth' => ['method' => 'otp', 'code' => $code], 'payload_hash' => $hash], $key === null ? [] : ['Idempotency-Key' => $key]);

        // ---- A (duties): the two-step approval, with every refusal on the way
        $r = $pay($A)->assertStatus(201)->assertJsonPath('data.status', 'pending')->assertJsonPath('data.amount_minor', 125_000);
        $req = (string) $r->json('data.id');
        $hash = (string) $r->json('data.payload_hash');
        $this->assertSame($req, $pay($A)->json('data.id'), 'one live request per charge');
        $code = $otp($req);
        $approve($req, $hash, $code, null)->assertStatus(422)->assertJsonPath('code', 'idempotency_key_required');
        $approve($req, str_repeat('a', 64), $code, 'key-A-0001')->assertStatus(409)->assertJsonPath('code', 'payload_changed');
        $approve($req, $hash, $code === '000000' ? '111111' : '000000', 'key-A-0001')->assertStatus(422)->assertJsonPath('code', 'reauth_failed');
        $this->sendAs($t['x'], 'POST', "{$api}/customer/wallet/deduction-requests/{$req}/approve", ['auth' => ['method' => 'otp', 'code' => $code], 'payload_hash' => $hash], ['Idempotency-Key' => 'key-A-0001'])->assertStatus(404);
        foreach (['f1', 's'] as $staff) { // staff have no route to approve a customer's deduction
            $this->sendAs($t[$staff], 'POST', "{$api}/customer/wallet/deduction-requests/{$req}/approve", ['auth' => ['method' => 'otp', 'code' => $code], 'payload_hash' => $hash], ['Idempotency-Key' => 'key-A-0001'])->assertStatus(403);
            $this->sendAs($t[$staff], 'POST', "{$api}/admin/finance/deposits/{$req}/approve")->assertStatus(404);
        }
        $this->assertSame(424_000, (int) $this->getAs($c, "{$api}/customer/wallet")->json('data.accounts.0.balance_minor'));
        $approve($req, $hash, $code, 'key-A-0001')->assertOk()->assertJsonPath('data.charge.status', 'paid')->assertJsonPath('data.balance_minor', 299_000)->assertJsonPath('data.replayed', false);
        $approve($req, $hash, $code, 'key-A-0001')->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.balance_minor', 299_000); // same key: the original result
        $approve($req, $hash, $code, 'key-A-0002')->assertStatus(409)->assertJsonPath('code', 'approval_already_used');
        $pay($A)->assertStatus(409)->assertJsonPath('code', 'charge_already_paid');

        // ---- B: rejected request, then a new one is paid
        $r = $pay($B)->assertStatus(201);
        $this->sendAs($c, 'POST', "{$api}/customer/wallet/deduction-requests/".$r->json('data.id').'/reject')->assertOk()->assertJsonPath('data.status', 'rejected');
        $approve((string) $r->json('data.id'), (string) $r->json('data.payload_hash'), '123456', 'key-B-0001')->assertStatus(409)->assertJsonPath('code', 'approval_already_used');
        $r = $pay($B)->assertStatus(201);
        $this->assertNotSame($req, $r->json('data.id'));
        $approve((string) $r->json('data.id'), (string) $r->json('data.payload_hash'), $otp((string) $r->json('data.id')), 'key-B-0001')->assertOk()->assertJsonPath('data.charge.status', 'paid');

        // ---- C: a request left past its TTL expires (lazily and by the command); a fresh one works
        $r = $pay($C)->assertStatus(201);
        $old = (string) $r->json('data.id');
        $oldHash = (string) $r->json('data.payload_hash');
        $oldCode = $otp($old);
        $this->travel(11)->minutes();
        $this->sendAs($c, 'POST', "{$api}/customer/wallet/deduction-requests/{$old}/otp")->assertStatus(409)->assertJsonPath('code', 'approval_expired');
        $approve($old, $oldHash, $oldCode, 'key-C-0001')->assertStatus(409)->assertJsonPath('code', 'approval_expired');
        $this->getAs($c, "{$api}/customer/wallet/deduction-requests/{$old}")->assertJsonPath('data.status', 'expired');
        $this->artisan('portak:wallet:expire')->assertExitCode(0);
        $r = $pay($C)->assertStatus(201);
        $this->assertNotSame($old, $r->json('data.id'));
        $approve((string) $r->json('data.id'), (string) $r->json('data.payload_hash'), $otp((string) $r->json('data.id')), 'key-C-0002')->assertOk();

        // ---- D: not enough money. The code is NOT burnt: after a top-up the same code succeeds.
        $r = $pay($D)->assertStatus(201);
        $dReq = (string) $r->json('data.id');
        $dHash = (string) $r->json('data.payload_hash');
        $dCode = $otp($dReq);
        $approve($dReq, $dHash, $dCode, 'key-D-0001')->assertStatus(402)->assertJsonPath('code', 'insufficient_funds');
        $this->assertSame(99_000, (int) $this->getAs($c, "{$api}/customer/wallet")->json('data.accounts.0.balance_minor'));
        $dep2 = (string) $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/deposits", ['customer_id' => $customer->id, 'currency' => 'SDG', 'amount_minor' => 1_000, 'method' => 'cash'])->assertStatus(201)->json('data.id');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/deposits/{$dep2}/reject", ['reason' => 'wrong amount'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $dep3 = (string) $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/deposits", ['customer_id' => $customer->id, 'currency' => 'SDG', 'amount_minor' => 1_000, 'method' => 'cash'])->assertStatus(201)->json('data.id');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/deposits/{$dep3}/approve")->assertOk();
        $approve($dReq, $dHash, $dCode, 'key-D-0002')->assertOk()->assertJsonPath('data.charge.status', 'paid')->assertJsonPath('data.balance_minor', 0);

        // ---- every charge is settled: the shipment closes (and a paid charge's duties can no longer be re-assessed: case is cleared)
        $this->sendAs($t['s'], 'POST', "{$api}/admin/shipments/{$ship}/advance", ['to' => 'closed'])->assertOk()->assertJsonPath('data.status', 'closed');

        // ---- refund of a PAID charge: maker-checker, bounded, credits the wallet through the ledger
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/refund-requests", ['charge_id' => $A, 'amount_minor' => 125_001, 'reason' => 'too much'])->assertStatus(422)->assertJsonPath('code', 'refund_exceeds_paid');
        $this->sendAs($t['ops'], 'POST', "{$api}/admin/finance/refund-requests", ['charge_id' => $A, 'amount_minor' => 1, 'reason' => 'x'])->assertStatus(403);
        $ref = (string) $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/refund-requests", ['charge_id' => $A, 'amount_minor' => 25_000, 'reason' => 'partial customs refund'])->assertStatus(201)->json('data.id');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/refund-requests", ['charge_id' => $A, 'amount_minor' => 100_001, 'reason' => 'pending counts'])->assertStatus(422)->assertJsonPath('code', 'refund_exceeds_paid');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/refund-requests/{$ref}/approve")->assertStatus(403)->assertJsonPath('code', 'maker_checker_violation');
        $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/refund-requests/{$ref}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/refund-requests/{$ref}/approve")->assertStatus(409);
        $this->assertSame(25_000, (int) $this->getAs($c, "{$api}/customer/wallet")->json('data.accounts.0.balance_minor'));
        $this->assertSame(25_000, collect($this->getAs($c, "{$api}/customer/charges?shipment_id={$ship}")->json('data.charges'))->firstWhere('id', $A)['refunded_minor']);
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/refund-requests", ['charge_id' => $A, 'amount_minor' => 100_001, 'reason' => 'beyond remaining'])->assertStatus(422);

        // ---- books: ledger = 2 deposits + 4 deductions + 1 refund; the cache equals the ledger
        $ledger = $this->getAs($c, "{$api}/customer/wallet/ledger?currency=SDG")->assertOk();
        $this->assertCount(7, $ledger->json('data.entries'));
        $this->assertSame(['refund', 'deduction', 'deposit', 'deduction', 'deduction', 'deduction', 'deposit'], array_column($ledger->json('data.entries'), 'kind'));
        $this->artisan('portak:wallet:reconcile')->assertExitCode(0);
        $sum = $this->getAs($t['f1'], "{$api}/admin/finance/summary?currency=SDG")->assertOk();
        $sum->assertJsonPath('data.wallets.reconciled', true)->assertJsonPath('data.wallets.deposited_minor', 425_000)->assertJsonPath('data.wallets.deducted_minor', 425_000)->assertJsonPath('data.wallets.refunded_minor', 25_000);
        $this->getAs($t['ops'], "{$api}/admin/finance/summary")->assertStatus(403);

        // ---- transport settlement: maker-checker, own-company visibility, one settlement per trip
        $orgId = $p['company']->id;
        $now = now()->toDateString();
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements", ['organization_id' => $p['office']->id, 'currency' => 'SDG', 'period_start' => $now, 'period_end' => $now])->assertStatus(422)->assertJsonPath('code', 'not_a_transport_company');
        $st = (string) $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements", ['organization_id' => $orgId, 'currency' => 'SDG', 'period_start' => $now, 'period_end' => $now])->assertStatus(201)->json('data.id');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements/{$st}/submit")->assertStatus(422)->assertJsonPath('code', 'settlement_empty');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements/{$st}/lines", ['trip_id' => $trip, 'amount_minor' => 0])->assertStatus(422);
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements/{$st}/lines", ['trip_id' => $trip, 'amount_minor' => 80_000, 'note' => 'Khartoum run'])->assertStatus(201)->assertJsonPath('data.total_minor', 80_000);
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements/{$st}/lines", ['trip_id' => $trip, 'amount_minor' => 1])->assertStatus(409)->assertJsonPath('code', 'trip_already_settled');
        $this->assertSame([], $this->getAs($t['owner'], "{$api}/transport/settlements")->assertOk()->json('data.settlements'), 'drafts are invisible to the company');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements/{$st}/submit")->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements/{$st}/lines", ['trip_id' => $trip, 'amount_minor' => 1])->assertStatus(409)->assertJsonPath('code', 'settlement_state_invalid');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements/{$st}/approve")->assertStatus(403)->assertJsonPath('code', 'maker_checker_violation');
        $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/settlements/{$st}/pay", ['payment_reference' => 'BANK-9'])->assertStatus(409)->assertJsonPath('code', 'settlement_state_invalid');
        $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/settlements/{$st}/reject", ['reason' => 'amount?'])->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.rejected_reason', 'amount?');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements/{$st}/submit")->assertOk();
        $this->assertCount(1, $this->getAs($t['owner'], "{$api}/transport/settlements")->assertOk()->json('data.settlements'));
        $this->getAs($t['owner'], "{$api}/transport/settlements/{$st}")->assertOk()->assertJsonPath('data.lines.0.amount_minor', 80_000);
        $this->assertSame([], $this->getAs($t['otherOwner'], "{$api}/transport/settlements")->json('data.settlements'));
        $this->getAs($t['otherOwner'], "{$api}/transport/settlements/{$st}")->assertStatus(404);
        $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/settlements/{$st}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/settlements/{$st}/pay", [])->assertStatus(422);
        $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/settlements/{$st}/pay", ['payment_reference' => 'BANK-9'])->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.payment_reference', 'BANK-9');
        $this->sendAs($t['f2'], 'POST', "{$api}/admin/finance/settlements/{$st}/pay", ['payment_reference' => 'BANK-10'])->assertStatus(409);
        $this->getAs($t['owner'], "{$api}/transport/settlements")->assertJsonPath('data.settlements.0.status', 'paid');
        $other = (string) $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements", ['organization_id' => $p['otherCompany']->id, 'currency' => 'SDG', 'period_start' => $now, 'period_end' => $now])->assertStatus(201)->json('data.id');
        $this->sendAs($t['f1'], 'POST', "{$api}/admin/finance/settlements/{$other}/lines", ['trip_id' => $trip, 'amount_minor' => 5])->assertStatus(422)->assertJsonPath('code', 'trip_not_settleable');
    }
}
