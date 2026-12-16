<?php

declare(strict_types=1);

namespace Tests\Feature\Shipments;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\InteractsWithRuntimeRole;

/** Step 06: the database itself protects issued quotes, decisions, history, charges and tenant boundaries (PostgreSQL). */
final class ShipmentDatabaseTest extends AuthzTestCase
{
    use InteractsWithRuntimeRole;

    private function service(): int
    {
        return (int) DB::table('services')->where('key', 'sea_freight')->value('id');
    }

    /** @return array{request: string, quote: string, line: int} */
    private function quote(int $customerId, ?int $orgId = null, string $status = 'issued'): array
    {
        $request = (string) Str::uuid();
        $quote = (string) Str::uuid();
        DB::table('shipment_requests')->insert([
            'id' => $request, 'reference' => 'SR-'.strtoupper(Str::random(8)), 'customer_id' => $customerId, 'organization_id' => $orgId, 'country_code' => 'SD',
            'entry_path' => 'already_purchased', 'status' => 'quoted', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('customer_quotes')->insert([
            'id' => $quote, 'reference' => 'QT-'.strtoupper(Str::random(8)), 'request_id' => $request, 'customer_id' => $customerId, 'organization_id' => $orgId,
            'version' => 1, 'status' => 'draft', 'currency_code' => 'SDG', 'total_minor' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $line = (int) DB::table('customer_quote_lines')->insertGetId(['quote_id' => $quote, 'position' => 1, 'service_id' => $this->service(), 'source' => 'manual', 'description' => '{"en":"x"}', 'amount_minor' => 100, 'created_at' => now()]);
        if ($status !== 'draft') {
            DB::table('customer_quotes')->where('id', $quote)->update(['status' => 'issued', 'total_minor' => 100, 'issued_at' => now(), 'valid_until' => now()->addDay()]);
        }

        return ['request' => $request, 'quote' => $quote, 'line' => $line];
    }

    private function shipment(array $q, int $customerId, ?int $orgId = null): string
    {
        DB::table('customer_quotes')->where('id', $q['quote'])->update(['status' => 'accepted']);
        $id = (string) Str::uuid();
        DB::table('shipments')->insert([
            'id' => $id, 'tracking_number' => 'PK-'.strtoupper(Str::random(8)), 'request_id' => $q['request'], 'quote_id' => $q['quote'], 'customer_id' => $customerId,
            'organization_id' => $orgId, 'country_code' => 'SD', 'entry_path' => 'already_purchased', 'status' => 'accepted', 'currency_code' => 'SDG', 'total_minor' => 100,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    public function test_an_issued_quote_is_frozen_and_its_status_machine_is_enforced(): void
    {
        $this->requirePostgres();
        $u = $this->customer();
        $q = $this->quote($u->id);

        $this->assertDatabaseRefuses(fn () => DB::table('customer_quote_lines')->where('id', $q['line'])->update(['amount_minor' => 1]));
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quote_lines')->where('id', $q['line'])->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quote_lines')->insert(['quote_id' => $q['quote'], 'position' => 2, 'source' => 'manual', 'description' => '{}', 'amount_minor' => 1, 'created_at' => now()]));
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quotes')->where('id', $q['quote'])->update(['total_minor' => 5]));
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quotes')->where('id', $q['quote'])->update(['currency_code' => 'USD']));
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quotes')->where('id', $q['quote'])->update(['valid_until' => now()->addYear()]));
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quotes')->where('id', $q['quote'])->update(['status' => 'draft']));
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quotes')->where('id', $q['quote'])->update(['version' => 2]));
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quotes')->where('id', $q['quote'])->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quotes')->where('id', $q['quote'])->update(['status' => 'bogus']));

        DB::table('customer_quotes')->where('id', $q['quote'])->update(['status' => 'rejected']);
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quotes')->where('id', $q['quote'])->update(['status' => 'accepted']), 'a decided quote is terminal');
    }

    public function test_a_draft_quote_stays_editable_and_only_one_quote_is_open_per_request(): void
    {
        $this->requirePostgres();
        $u = $this->customer();
        $q = $this->quote($u->id, null, 'draft');

        DB::table('customer_quote_lines')->where('id', $q['line'])->update(['amount_minor' => 7]);
        $this->assertSame(7, (int) DB::table('customer_quote_lines')->where('id', $q['line'])->value('amount_minor'));
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quotes')->insert([
            'id' => (string) Str::uuid(), 'reference' => 'QT-DUPLICAT', 'request_id' => $q['request'], 'customer_id' => $u->id, 'version' => 2, 'status' => 'draft',
            'currency_code' => 'SDG', 'total_minor' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]), 'at most one open quote per request');
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quotes')->where('id', $q['quote'])->update(['status' => 'accepted']), 'draft cannot jump to accepted');
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quotes')->where('id', $q['quote'])->update(['status' => 'issued']), 'issued needs issued_at and valid_until');
        DB::table('customer_quotes')->where('id', $q['quote'])->delete(); // a draft may be discarded
        $this->assertSame(0, DB::table('customer_quote_lines')->where('quote_id', $q['quote'])->count());
    }

    public function test_decisions_history_and_charges_are_append_only_or_immutable(): void
    {
        $this->requirePostgres();
        $u = $this->customer();
        $q = $this->quote($u->id);
        DB::table('customer_quote_decisions')->insert(['quote_id' => $q['quote'], 'decision' => 'accepted', 'decided_by' => $u->id, 'created_at' => now()]);
        $ship = $this->shipment($q, $u->id);
        DB::table('shipment_status_history')->insert(['shipment_id' => $ship, 'from_status' => null, 'to_status' => 'accepted', 'created_at' => now()]);
        $charge = (string) Str::uuid();
        DB::table('charges')->insert(['id' => $charge, 'shipment_id' => $ship, 'quote_line_id' => $q['line'], 'description' => '{}', 'amount_minor' => 100, 'currency_code' => 'SDG', 'status' => 'proposed', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertDatabaseRefuses(fn () => DB::table('customer_quote_decisions')->insert(['quote_id' => $q['quote'], 'decision' => 'rejected', 'decided_by' => $u->id, 'created_at' => now()]), 'one decision per quote');
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quote_decisions')->where('quote_id', $q['quote'])->update(['decision' => 'rejected']));
        $this->assertDatabaseRefuses(fn () => DB::table('customer_quote_decisions')->where('quote_id', $q['quote'])->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('shipment_status_history')->where('shipment_id', $ship)->update(['to_status' => 'closed']));
        $this->assertDatabaseRefuses(fn () => DB::table('shipment_status_history')->where('shipment_id', $ship)->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('charges')->where('id', $charge)->update(['amount_minor' => 1]));
        $this->assertDatabaseRefuses(fn () => DB::table('charges')->where('id', $charge)->update(['currency_code' => 'USD']));
        $this->assertDatabaseRefuses(fn () => DB::table('charges')->where('id', $charge)->update(['status' => 'approved']), 'approval needs the customer approval record (Step 08)');
        $this->assertDatabaseRefuses(fn () => DB::table('charges')->where('id', $charge)->update(['status' => 'paid']), 'proposed cannot jump to paid');
        DB::table('charges')->where('id', $charge)->update(['status' => 'void']); // an unpaid charge may be voided
        $this->assertDatabaseRefuses(fn () => DB::table('charges')->where('id', $charge)->update(['status' => 'free']));
    }

    public function test_a_shipment_is_unique_per_quote_and_per_request_and_keeps_its_identity(): void
    {
        $this->requirePostgres();
        $u = $this->customer();
        $q = $this->quote($u->id);
        $ship = $this->shipment($q, $u->id);

        $this->assertDatabaseRefuses(fn () => DB::table('shipments')->insert([
            'id' => (string) Str::uuid(), 'tracking_number' => 'PK-SECONDXX', 'request_id' => $q['request'], 'quote_id' => $q['quote'], 'customer_id' => $u->id,
            'country_code' => 'SD', 'entry_path' => 'already_purchased', 'status' => 'accepted', 'currency_code' => 'SDG', 'total_minor' => 100, 'created_at' => now(), 'updated_at' => now(),
        ]), 'a second shipment for the same accepted quote');
        $this->assertDatabaseRefuses(fn () => DB::table('shipments')->where('id', $ship)->update(['total_minor' => 1]));
        $this->assertDatabaseRefuses(fn () => DB::table('shipments')->where('id', $ship)->update(['tracking_number' => 'PK-CHANGEDXX']));
        $this->assertDatabaseRefuses(fn () => DB::table('shipments')->where('id', $ship)->update(['status' => 'flying']));
        DB::table('shipments')->where('id', $ship)->update(['status' => 'cancelled']);
        $this->assertDatabaseRefuses(fn () => DB::table('shipments')->where('id', $ship)->update(['status' => 'arrived']), 'a cancelled shipment is terminal');

        $r = $this->quote($this->customer()->id)['request'];
        DB::table('shipment_requests')->where('id', $r)->update(['status' => 'cancelled']);
        $this->assertDatabaseRefuses(fn () => DB::table('shipment_requests')->where('id', $r)->update(['status' => 'draft']));
        $this->assertDatabaseRefuses(fn () => DB::table('shipment_requests')->where('id', $r)->update(['entry_path' => 'new_importer']));
    }

    public function test_rls_gives_requests_quotes_and_shipments_to_their_owner_organisation_and_platform_staff_only(): void
    {
        $this->requirePostgres();
        $alice = $this->customer();
        $bob = $this->customer();
        $staff = $this->staff([], 'admin');
        $org = $this->organization('customs_office', 'active', 'Broker');
        $member = $this->grant($this->customer(), 'customs_broker', $org);

        $a = $this->quote($alice->id);
        $b = $this->quote($bob->id);
        $o = $this->quote($alice->id, $org->id);
        $sa = $this->shipment($a, $alice->id);
        $this->shipment($b, $bob->id);
        DB::table('shipment_status_history')->insert(['shipment_id' => $sa, 'to_status' => 'accepted', 'created_at' => now()]);
        DB::table('charges')->insert(['id' => (string) Str::uuid(), 'shipment_id' => $sa, 'quote_line_id' => $a['line'], 'description' => '{}', 'amount_minor' => 100, 'currency_code' => 'SDG', 'created_at' => now(), 'updated_at' => now()]);
        $this->useRuntimeRole();

        $count = fn (string $t): int => DB::table($t)->count();
        $tables = ['shipment_requests' => [0, 2, 1, 1, 3], 'customer_quotes' => [0, 2, 1, 1, 3], 'customer_quote_lines' => [0, 2, 1, 1, 3], 'shipments' => [0, 1, 1, 0, 2]];
        foreach ($tables as $table => [$none, $aliceN, $bobN, $orgN, $staffN]) {
            $this->withRls([], fn () => $this->assertSame($none, $count($table), "{$table}: no context"));
            $this->withRls(['app.current_user' => (string) $alice->id], fn () => $this->assertSame($aliceN, $count($table), "{$table}: alice"));
            $this->withRls(['app.current_user' => (string) $bob->id], fn () => $this->assertSame($bobN, $count($table), "{$table}: bob"));
            $this->withRls(['app.current_user' => (string) $member->id, 'app.current_org' => (string) $org->id], fn () => $this->assertSame($orgN, $count($table), "{$table}: org member"));
            $this->withRls(['app.current_user' => (string) $staff->id, 'app.platform_access' => 'on'], fn () => $this->assertSame($staffN, $count($table), "{$table}: staff"));
        }
        $this->withRls(['app.current_user' => (string) $alice->id], function () use ($count): void {
            $this->assertSame(1, $count('charges'));
            $this->assertSame(1, $count('shipment_status_history'));
        });
        $this->withRls(['app.current_user' => (string) $bob->id], function () use ($count): void {
            $this->assertSame(0, $count('charges'), 'charges follow their shipment');
            $this->assertSame(0, $count('shipment_status_history'));
        });

        // Bob cannot touch Alice's rows or plant rows for her.
        $this->withRls(['app.current_user' => (string) $bob->id], function () use ($a): void {
            $this->assertSame(0, DB::table('shipment_requests')->where('id', $a['request'])->update(['staff_message' => 'x']));
            $this->assertSame(0, DB::table('customer_quote_decisions')->where('quote_id', $a['quote'])->count());
        });
        $this->assertDatabaseRefuses(fn () => $this->withRls(['app.current_user' => (string) $bob->id], fn () => DB::table('customer_quote_decisions')->insert(['quote_id' => $a['quote'], 'decision' => 'accepted', 'decided_by' => $bob->id, 'created_at' => now()])));
        $this->assertDatabaseRefuses(fn () => $this->withRls(['app.current_user' => (string) $bob->id], fn () => DB::table('shipments')->insert([
            'id' => (string) Str::uuid(), 'tracking_number' => 'PK-PLANTED1', 'request_id' => $b['request'], 'quote_id' => $b['quote'], 'customer_id' => $alice->id,
            'country_code' => 'SD', 'entry_path' => 'already_purchased', 'status' => 'accepted', 'currency_code' => 'SDG', 'total_minor' => 1, 'created_at' => now(), 'updated_at' => now(),
        ])));
    }
}
