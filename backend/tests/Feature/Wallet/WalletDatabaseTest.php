<?php

declare(strict_types=1);

namespace Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\InteractsWithRuntimeRole;

/** Step 08: the database itself protects money — no overdraft, no edits, no debit without the customer's exact approval (PostgreSQL). */
final class WalletDatabaseTest extends AuthzTestCase
{
    use InteractsWithRuntimeRole;

    private function approvedCharge(User $u, int $amount = 600): string
    {
        $request = (string) Str::uuid();
        $quote = (string) Str::uuid();
        $ship = (string) Str::uuid();
        $charge = (string) Str::uuid();
        $service = (int) DB::table('services')->where('key', 'sea_freight')->value('id');
        DB::table('shipment_requests')->insert(['id' => $request, 'reference' => 'SR-'.Str::upper(Str::random(8)), 'customer_id' => $u->id, 'country_code' => 'SD', 'entry_path' => 'already_purchased', 'status' => 'quoted', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('customer_quotes')->insert(['id' => $quote, 'reference' => 'QT-'.Str::upper(Str::random(8)), 'request_id' => $request, 'customer_id' => $u->id, 'version' => 1, 'status' => 'draft', 'currency_code' => 'SDG', 'total_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $line = (int) DB::table('customer_quote_lines')->insertGetId(['quote_id' => $quote, 'position' => 1, 'service_id' => $service, 'source' => 'manual', 'description' => '{"en":"x"}', 'amount_minor' => $amount, 'created_at' => now()]);
        DB::table('customer_quotes')->where('id', $quote)->update(['status' => 'issued', 'total_minor' => $amount, 'issued_at' => now(), 'valid_until' => now()->addDay()]);
        DB::table('customer_quotes')->where('id', $quote)->update(['status' => 'accepted']);
        DB::table('shipments')->insert(['id' => $ship, 'tracking_number' => 'PK-'.Str::upper(Str::random(8)), 'request_id' => $request, 'quote_id' => $quote, 'customer_id' => $u->id, 'country_code' => 'SD', 'entry_path' => 'already_purchased', 'status' => 'accepted', 'currency_code' => 'SDG', 'total_minor' => $amount, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('charges')->insert(['id' => $charge, 'shipment_id' => $ship, 'quote_line_id' => $line, 'service_id' => $service, 'description' => '{"en":"x"}', 'amount_minor' => $amount, 'currency_code' => 'SDG', 'status' => 'proposed', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('charge_approvals')->insert(['charge_id' => $charge, 'customer_id' => $u->id, 'amount_minor' => $amount, 'currency_code' => 'SDG', 'approved_at' => now()]);
        DB::table('charges')->where('id', $charge)->update(['status' => 'approved', 'approved_at' => now()]);

        return $charge;
    }

    private function account(User $u, int $funds = 0): int
    {
        $id = (int) DB::table('wallet_accounts')->insertGetId(['owner_user_id' => $u->id, 'currency_code' => 'SDG', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        if ($funds > 0) {
            DB::table('wallet_ledger_entries')->insert(['wallet_account_id' => $id, 'direction' => 'credit', 'amount_minor' => $funds, 'currency_code' => 'SDG', 'kind' => 'deposit', 'idempotency_key' => 'seed:'.$id, 'created_at' => now()]);
        }

        return $id;
    }

    private function request(int $account, User $u, string $charge, int $amount = 600): array
    {
        $id = (string) Str::uuid();
        $hash = str_repeat('c', 64);
        DB::table('wallet_deduction_requests')->insert(['id' => $id, 'wallet_account_id' => $account, 'customer_id' => $u->id, 'amount_minor' => $amount, 'currency_code' => 'SDG', 'purpose' => 'charge_payment', 'subject_type' => 'charge', 'subject_id' => $charge,
            'payload_hash' => $hash, 'status' => 'pending', 'requested_by' => $u->id, 'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now()]);

        return ['id' => $id, 'hash' => $hash];
    }

    private function approval(string $req, User $u, string $hash, int $amount = 600, string $decision = 'approved'): int
    {
        return (int) DB::table('wallet_deduction_approvals')->insertGetId(['deduction_request_id' => $req, 'customer_id' => $u->id, 'decision' => $decision, 'amount_minor' => $amount, 'currency_code' => 'SDG', 'payload_hash' => $hash,
            'auth_method' => $decision === 'approved' ? 'otp' : 'session', 'decided_at' => now()]);
    }

    private function debit(int $account, int $approval, int $amount, string $key): bool
    {
        return DB::table('wallet_ledger_entries')->insert(['wallet_account_id' => $account, 'direction' => 'debit', 'amount_minor' => $amount, 'currency_code' => 'SDG', 'kind' => 'deduction', 'deduction_approval_id' => $approval, 'idempotency_key' => $key, 'created_at' => now()]);
    }

    public function test_the_ledger_is_append_only_and_the_balance_can_never_go_negative(): void
    {
        $this->requirePostgres();
        $u = $this->customer();
        $acc = $this->account($u, 1000);
        $this->assertSame(1000, (int) DB::table('wallet_balances')->where('wallet_account_id', $acc)->value('balance_minor'));

        $this->assertDatabaseRefuses(fn () => DB::table('wallet_balances')->where('wallet_account_id', $acc)->update(['balance_minor' => -1]), 'overdraft');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_ledger_entries')->where('wallet_account_id', $acc)->update(['amount_minor' => 1]));
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_ledger_entries')->where('wallet_account_id', $acc)->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_ledger_entries')->insert(['wallet_account_id' => $acc, 'direction' => 'credit', 'amount_minor' => 0, 'currency_code' => 'SDG', 'kind' => 'deposit', 'idempotency_key' => 'z', 'created_at' => now()]), 'zero amount');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_ledger_entries')->insert(['wallet_account_id' => $acc, 'direction' => 'debit', 'amount_minor' => 5, 'currency_code' => 'SDG', 'kind' => 'deposit', 'idempotency_key' => 'z2', 'created_at' => now()]), 'a deposit is never a debit');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_ledger_entries')->insert(['wallet_account_id' => $acc, 'direction' => 'credit', 'amount_minor' => 5, 'currency_code' => 'USD', 'kind' => 'deposit', 'idempotency_key' => 'z3', 'created_at' => now()]), 'currency must match the account');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_ledger_entries')->insert(['wallet_account_id' => $acc, 'direction' => 'credit', 'amount_minor' => 5, 'currency_code' => 'SDG', 'kind' => 'deposit', 'idempotency_key' => 'seed:'.$acc, 'created_at' => now()]), 'idempotency key is unique');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_accounts')->where('id', $acc)->update(['owner_user_id' => $this->customer()->id]), 'owner is immutable');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_accounts')->insert(['owner_user_id' => $u->id, 'currency_code' => 'SDG', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]), 'one account per currency');
    }

    public function test_a_deduction_needs_the_exact_approval_of_the_account_owner(): void
    {
        $this->requirePostgres();
        $u = $this->customer();
        $other = $this->customer();
        $acc = $this->account($u, 1000);
        $charge = $this->approvedCharge($u);
        ['id' => $req, 'hash' => $hash] = $this->request($acc, $u, $charge);

        $this->assertDatabaseRefuses(fn () => $this->approval($req, $other, $hash), 'another customer cannot approve');
        $this->assertDatabaseRefuses(fn () => $this->approval($req, $u, str_repeat('d', 64)), 'wrong payload hash');
        $this->assertDatabaseRefuses(fn () => $this->approval($req, $u, $hash, 599), 'wrong amount');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deduction_approvals')->insert(['deduction_request_id' => $req, 'customer_id' => $u->id, 'decision' => 'approved', 'amount_minor' => 600, 'currency_code' => 'SDG', 'payload_hash' => $hash, 'auth_method' => 'session', 'decided_at' => now()]), 'an approval needs a fresh OTP');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_ledger_entries')->insert(['wallet_account_id' => $acc, 'direction' => 'debit', 'amount_minor' => 600, 'currency_code' => 'SDG', 'kind' => 'deduction', 'idempotency_key' => 'nope', 'created_at' => now()]), 'no debit without an approval');

        $approval = $this->approval($req, $u, $hash);
        $this->assertDatabaseRefuses(fn () => $this->approval($req, $u, $hash), 'one decision per request');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deduction_approvals')->where('id', $approval)->update(['amount_minor' => 1]));
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deduction_approvals')->where('id', $approval)->delete());
        $this->assertDatabaseRefuses(fn () => $this->debit($acc, $approval, 601, 'big'), 'the debit must equal the approved amount');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deduction_requests')->where('id', $req)->update(['status' => 'executed']), 'executed only together with its debit');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deduction_requests')->where('id', $req)->update(['amount_minor' => 1]), 'payload immutable');

        $this->debit($acc, $approval, 600, 'ok');
        $this->assertSame(400, (int) DB::table('wallet_balances')->where('wallet_account_id', $acc)->value('balance_minor'));
        $this->assertDatabaseRefuses(fn () => $this->debit($acc, $approval, 600, 'again'), 'an approval is spent once');
        DB::table('wallet_deduction_requests')->where('id', $req)->update(['status' => 'executed', 'executed_at' => now()]);
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deduction_requests')->where('id', $req)->update(['status' => 'pending']), 'a decided request is final');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deduction_requests')->where('id', $req)->delete());
    }

    public function test_an_overdraft_debit_is_refused_even_with_a_valid_approval(): void
    {
        $this->requirePostgres();
        $u = $this->customer();
        $acc = $this->account($u, 500);
        ['id' => $req, 'hash' => $hash] = $this->request($acc, $u, $this->approvedCharge($u));
        $approval = $this->approval($req, $u, $hash);

        $this->assertDatabaseRefuses(fn () => $this->debit($acc, $approval, 600, 'overdraft'), 'balance 500 < 600');
        $this->assertSame(500, (int) DB::table('wallet_balances')->where('wallet_account_id', $acc)->value('balance_minor'));
    }

    public function test_only_one_live_request_per_charge_and_expired_requests_cannot_be_approved(): void
    {
        $this->requirePostgres();
        $u = $this->customer();
        $acc = $this->account($u, 1000);
        $charge = $this->approvedCharge($u);
        ['id' => $req, 'hash' => $hash] = $this->request($acc, $u, $charge);
        $this->assertDatabaseRefuses(fn () => $this->request($acc, $u, $charge), 'second pending request for the same charge');
        DB::table('wallet_deduction_requests')->where('id', $req)->update(['expires_at' => now()->subMinute()]);
        $this->assertDatabaseRefuses(fn () => $this->approval($req, $u, $hash), 'expired');
    }

    public function test_charges_move_only_with_their_approval_and_payment_records(): void
    {
        $this->requirePostgres();
        $u = $this->customer();
        $acc = $this->account($u, 1000);
        $charge = $this->approvedCharge($u);

        $this->assertDatabaseRefuses(fn () => DB::table('charges')->where('id', $charge)->update(['status' => 'paid']), 'paid without a payment record');
        $this->assertDatabaseRefuses(fn () => DB::table('charges')->where('id', $charge)->update(['refunded_minor' => 1]), 'refund before payment');
        $this->assertDatabaseRefuses(fn () => DB::table('charge_approvals')->where('charge_id', $charge)->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('charge_approvals')->insert(['charge_id' => $charge, 'customer_id' => $u->id, 'amount_minor' => 600, 'currency_code' => 'SDG', 'approved_at' => now()]), 'one approval per charge');

        ['id' => $req, 'hash' => $hash] = $this->request($acc, $u, $charge);
        $approval = $this->approval($req, $u, $hash);
        $this->debit($acc, $approval, 600, 'pay');
        DB::table('wallet_deduction_requests')->where('id', $req)->update(['status' => 'executed', 'executed_at' => now()]);
        $entry = (int) DB::table('wallet_ledger_entries')->where('idempotency_key', 'pay')->value('id');
        $payment = ['id' => (string) Str::uuid(), 'charge_id' => $charge, 'deduction_request_id' => $req, 'ledger_entry_id' => $entry, 'amount_minor' => 600, 'currency_code' => 'SDG', 'created_at' => now()];
        $this->assertDatabaseRefuses(fn () => DB::table('payments')->insert(['amount_minor' => 599] + $payment), 'payment must equal the charge');
        DB::table('payments')->insert($payment);
        $this->assertDatabaseRefuses(fn () => DB::table('payments')->update(['amount_minor' => 1]));
        $this->assertDatabaseRefuses(fn () => DB::table('payments')->delete());
        DB::table('charges')->where('id', $charge)->update(['status' => 'paid', 'paid_at' => now()]);
        DB::table('charges')->where('id', $charge)->update(['refunded_minor' => 100]);
        $this->assertDatabaseRefuses(fn () => DB::table('charges')->where('id', $charge)->update(['refunded_minor' => 50]), 'refunds only grow');
        $this->assertDatabaseRefuses(fn () => DB::table('charges')->where('id', $charge)->update(['refunded_minor' => 601]), 'refund beyond the amount');
        $this->assertDatabaseRefuses(fn () => DB::table('charges')->where('id', $charge)->update(['status' => 'void']), 'paid is final');
    }

    public function test_maker_checker_is_enforced_by_the_database(): void
    {
        $this->requirePostgres();
        $u = $this->customer();
        $acc = $this->account($u);
        $maker = $this->staff([], 'finance');
        $checker = $this->staff([], 'finance');
        $dep = ['id' => (string) Str::uuid(), 'wallet_account_id' => $acc, 'amount_minor' => 10, 'currency_code' => 'SDG', 'method' => 'cash', 'status' => 'pending', 'created_by' => $maker->id, 'created_at' => now(), 'updated_at' => now()];
        DB::table('wallet_deposits')->insert($dep);
        $entry = fn (string $key) => DB::table('wallet_ledger_entries')->insertGetId(['wallet_account_id' => $acc, 'direction' => 'credit', 'amount_minor' => 10, 'currency_code' => 'SDG', 'kind' => 'deposit', 'idempotency_key' => $key, 'created_at' => now()]);
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deposits')->where('id', $dep['id'])->update(['status' => 'approved', 'decided_by' => $maker->id, 'ledger_entry_id' => $entry('m1')]), 'maker approving own deposit');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deposits')->where('id', $dep['id'])->update(['status' => 'approved', 'decided_by' => $checker->id]), 'approved needs its ledger entry');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deposits')->where('id', $dep['id'])->update(['amount_minor' => 99]));
        DB::table('wallet_deposits')->where('id', $dep['id'])->update(['status' => 'approved', 'decided_by' => $checker->id, 'ledger_entry_id' => $entry('m2')]);
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deposits')->where('id', $dep['id'])->update(['status' => 'rejected']), 'decided is final');
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deposits')->where('id', $dep['id'])->delete());
        DB::table('wallet_deposits')->insert(['id' => (string) Str::uuid(), 'external_reference' => 'R1'] + $dep);
        $this->assertDatabaseRefuses(fn () => DB::table('wallet_deposits')->insert(['id' => (string) Str::uuid(), 'external_reference' => 'R1'] + $dep), 'one deposit per transfer reference');
    }

    public function test_settlements_are_maker_checker_and_only_for_delivered_trips_of_the_company(): void
    {
        $this->requirePostgres();
        $company = $this->organization('transport_company', 'active', 'Co');
        $maker = $this->staff([], 'finance');
        $checker = $this->staff([], 'finance');
        $id = (string) Str::uuid();
        DB::table('settlements')->insert(['id' => $id, 'organization_id' => $company->id, 'currency_code' => 'SDG', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'status' => 'draft', 'total_minor' => 0, 'created_by' => $maker->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertDatabaseRefuses(fn () => DB::table('settlements')->where('id', $id)->update(['status' => 'paid']), 'no shortcut to paid');
        DB::table('settlements')->where('id', $id)->update(['status' => 'submitted', 'submitted_by' => $maker->id]);
        $this->assertDatabaseRefuses(fn () => DB::table('settlements')->where('id', $id)->update(['status' => 'approved', 'approved_by' => $maker->id]), 'maker cannot approve');
        $this->assertDatabaseRefuses(fn () => DB::table('settlement_lines')->insert(['settlement_id' => $id, 'trip_id' => (string) Str::uuid(), 'amount_minor' => 5, 'created_at' => now()]), 'lines change only in a draft');
        $this->assertDatabaseRefuses(fn () => DB::table('settlement_lines')->insert(['settlement_id' => $id, 'trip_id' => (string) Str::uuid(), 'amount_minor' => 5, 'created_at' => now()]), 'unknown trip');
        $this->assertDatabaseRefuses(fn () => DB::table('settlements')->where('id', $id)->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('settlements')->where('id', $id)->update(['organization_id' => $this->organization('transport_company', 'active', 'Other')->id]), 'organisation is immutable');
    }
}
