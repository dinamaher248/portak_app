<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\InteractsWithRuntimeRole;

/** Step 09: the database itself guards sourcing, quotations, Bills of Lading and tracking (PostgreSQL). */
final class ImportPathsDatabaseTest extends AuthzTestCase
{
    use InteractsWithRuntimeRole;

    private function request(string $path, int $customerId): string
    {
        $id = (string) Str::uuid();
        DB::table('shipment_requests')->insert(['id' => $id, 'reference' => 'SR-'.Str::upper(Str::random(8)), 'customer_id' => $customerId, 'country_code' => 'SD', 'entry_path' => $path, 'status' => 'in_review', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function sourcing(string $request): string
    {
        $id = (string) Str::uuid();
        DB::table('sourcing_requests')->insert(['id' => $id, 'reference' => 'SO-'.Str::upper(Str::random(8)), 'request_id' => $request, 'spec' => '{}', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function assignment(string $sourcing, int $org, string $status = 'offered'): string
    {
        $id = (string) Str::uuid();
        DB::table('sourcing_assignments')->insert(['id' => $id, 'sourcing_request_id' => $sourcing, 'partner_organization_id' => $org, 'status' => $status, 'assigned_by' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function quotation(string $assignment, bool $seal = true, int $total = 100): string
    {
        $id = (string) Str::uuid();
        DB::table('sourcing_quotations')->insert(['id' => $id, 'assignment_id' => $assignment, 'version' => (int) DB::table('sourcing_quotations')->where('assignment_id', $assignment)->max('version') + 1, 'spec_revision' => 1, 'currency_code' => 'CNY', 'total_minor' => 0, 'valid_until' => now()->addDays(5)->toDateString(), 'submitted_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sourcing_quotation_items')->insert(['quotation_id' => $id, 'position' => 1, 'kind' => 'goods', 'description' => 'x', 'amount_minor' => 100]);
        if ($seal) {
            DB::table('sourcing_quotations')->where('id', $id)->update(['total_minor' => $total, 'sealed_at' => now()]);
        }

        return $id;
    }

    public function test_sourcing_exists_only_for_new_importer_and_only_for_china_partners(): void
    {
        $this->requirePostgres();
        $c = $this->customer();
        $partner = $this->organization('china_partner', 'active', 'P');
        $company = $this->organization('transport_company', 'active', 'T');
        $this->assertDatabaseRefuses(fn () => $this->sourcing($this->request('already_purchased', $c->id)), 'Path 3 has no sourcing');
        $this->assertDatabaseRefuses(fn () => $this->sourcing($this->request('already_shipped', $c->id)), 'Path 2 has no sourcing');
        $s = $this->sourcing($this->request('new_importer', $c->id));
        $this->assertDatabaseRefuses(fn () => $this->assignment($s, $company->id), 'not a china partner');
        $a = $this->assignment($s, $partner->id);
        $this->assertDatabaseRefuses(fn () => $this->assignment($s, $partner->id), 'one active assignment per request');
        DB::table('sourcing_assignments')->where('id', $a)->update(['status' => 'declined']);
        $this->assignment($s, $partner->id); // a declined one frees the slot
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_assignments')->where('id', $a)->update(['status' => 'accepted']), 'a declined assignment is final');
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_assignments')->where('id', $a)->update(['partner_organization_id' => $company->id]));
    }

    public function test_quotations_are_sealed_and_their_history_is_append_only(): void
    {
        $this->requirePostgres();
        $c = $this->customer();
        $partner = $this->organization('china_partner', 'active', 'P');
        $a = $this->assignment($this->sourcing($this->request('new_importer', $c->id)), $partner->id);

        $this->assertDatabaseRefuses(fn () => $this->quotation($a, true, 999), 'total must equal the items');
        $q = $this->quotation($a);
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_quotation_items')->insert(['quotation_id' => $q, 'position' => 2, 'kind' => 'other', 'description' => 'late', 'amount_minor' => 5]), 'sealed');
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_quotation_items')->where('quotation_id', $q)->update(['amount_minor' => 1]));
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_quotation_items')->where('quotation_id', $q)->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_quotations')->where('id', $q)->update(['total_minor' => 1]));
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_quotations')->where('id', $q)->update(['currency_code' => 'USD']));
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_quotations')->where('id', $q)->delete());
        DB::table('sourcing_quotations')->where('id', $q)->update(['status' => 'superseded']); // the one allowed change

        $s = DB::table('sourcing_assignments')->where('id', $a)->value('sourcing_request_id');
        DB::table('sourcing_clarifications')->insert(['sourcing_request_id' => $s, 'assignment_id' => $a, 'direction' => 'portak_to_partner', 'author_user_id' => 1, 'message' => 'q']);
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_clarifications')->update(['message' => 'edited']));
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_clarifications')->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_clarifications')->insert(['sourcing_request_id' => $s, 'assignment_id' => $a, 'direction' => 'sideways', 'author_user_id' => 1, 'message' => 'x']));
    }

    public function test_adoptions_need_a_sealed_quotation_and_one_live_adoption(): void
    {
        $this->requirePostgres();
        $c = $this->customer();
        $partner = $this->organization('china_partner', 'active', 'P');
        $s = $this->sourcing($this->request('new_importer', $c->id));
        $a = $this->assignment($s, $partner->id);
        $open = $this->quotation($a, false);
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_adoptions')->insert(['sourcing_request_id' => $s, 'quotation_id' => $open, 'currency_code' => 'SDG', 'customer_amount_minor' => 5, 'adopted_by' => 1]), 'unsealed');
        $q = $this->quotation($a);
        DB::table('sourcing_adoptions')->insert(['sourcing_request_id' => $s, 'quotation_id' => $q, 'currency_code' => 'SDG', 'customer_amount_minor' => 500, 'adopted_by' => 1]);
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_adoptions')->insert(['sourcing_request_id' => $s, 'quotation_id' => $q, 'currency_code' => 'SDG', 'customer_amount_minor' => 600, 'adopted_by' => 1]), 'one live adoption');
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_adoptions')->update(['customer_amount_minor' => 1]));
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_adoptions')->delete());
        DB::table('sourcing_adoptions')->update(['superseded_at' => now()]);
        $this->assertDatabaseRefuses(fn () => DB::table('sourcing_adoptions')->update(['superseded_at' => null]), 'cannot be revived');
    }

    private function bl(string $request, string $number, string $carrier = '', string $status = 'uploaded', int $version = 1): string
    {
        $id = (string) Str::uuid();
        $file = (string) Str::uuid();
        DB::table('stored_files')->insert(['id' => $file, 'owner_user_id' => DB::table('shipment_requests')->where('id', $request)->value('customer_id'), 'purpose' => 'form_attachment', 'disk' => 'x', 'path' => 'p/'.$file, 'original_name' => 'b.png', 'mime' => 'image/png', 'size' => 1, 'sha256' => str_repeat('a', 64), 'status' => 'available', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('bills_of_lading')->insert([
            'id' => $id, 'request_id' => $request, 'version' => $version, 'customer_id' => DB::table('shipment_requests')->where('id', $request)->value('customer_id'), 'submission_id' => (string) Str::uuid(),
            'file_id' => $file, 'bl_number' => $number, 'carrier' => $carrier, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    public function test_bills_of_lading_are_unique_while_live_and_frozen_once_decided(): void
    {
        $this->requirePostgres();
        $c = $this->customer();
        $this->assertDatabaseRefuses(fn () => $this->bl($this->request('already_purchased', $c->id), 'B1'), 'only the already_shipped path');
        $r1 = $this->request('already_shipped', $c->id);
        $r2 = $this->request('already_shipped', $c->id);
        $b = $this->bl($r1, 'B1');
        $this->assertDatabaseRefuses(fn () => $this->bl($r2, 'B1'), 'same number and carrier while live');
        $this->bl($r2, 'B1', 'MSC'); // another carrier is another document
        DB::table('bills_of_lading')->where('id', $b)->update(['status' => 'rejected']);
        $this->bl($r2, 'B1', '', 'uploaded', 2); // a rejected one frees the number

        $this->assertDatabaseRefuses(fn () => DB::table('bills_of_lading')->where('id', $b)->update(['status' => 'verified']), 'a rejected B/L is frozen');
        $v = $this->bl($r1, 'B2', '', 'under_review', 2);
        $this->assertDatabaseRefuses(fn () => DB::table('bills_of_lading')->where('id', $v)->update(['status' => 'verified']), 'carrier required to verify');
        $this->assertDatabaseRefuses(fn () => DB::table('bills_of_lading')->where('id', $v)->update(['bl_number' => 'B3']), 'number immutable');
        DB::table('bills_of_lading')->where('id', $v)->update(['status' => 'verified', 'carrier' => 'MAERSK']);
        $this->assertDatabaseRefuses(fn () => DB::table('bills_of_lading')->where('id', $v)->update(['vessel' => 'X']), 'verified is frozen');
        $this->assertDatabaseRefuses(fn () => DB::table('bl_containers')->insert(['bill_of_lading_id' => $v, 'container_number' => 'MSCU1234567', 'created_at' => now(), 'updated_at' => now()]));
        $this->assertDatabaseRefuses(fn () => DB::table('bills_of_lading')->where('id', $v)->delete());
    }

    public function test_tracking_events_are_append_only_and_typed(): void
    {
        $this->requirePostgres();
        $c = $this->customer();
        $r = $this->request('already_shipped', $c->id);
        $q = (string) Str::uuid();
        DB::table('customer_quotes')->insert(['id' => $q, 'reference' => 'QT-'.Str::upper(Str::random(8)), 'request_id' => $r, 'customer_id' => $c->id, 'version' => 1, 'status' => 'draft', 'currency_code' => 'SDG', 'total_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('customer_quote_lines')->insert(['quote_id' => $q, 'position' => 1, 'service_id' => null, 'source' => 'manual', 'description' => '{"en":"x"}', 'amount_minor' => 100, 'created_at' => now()]);
        DB::table('customer_quotes')->where('id', $q)->update(['status' => 'issued', 'total_minor' => 100, 'issued_at' => now(), 'valid_until' => now()->addDay()]);
        DB::table('customer_quotes')->where('id', $q)->update(['status' => 'accepted']);
        $ship = (string) Str::uuid();
        DB::table('shipments')->insert(['id' => $ship, 'tracking_number' => 'PK-'.Str::upper(Str::random(8)), 'request_id' => $r, 'quote_id' => $q, 'customer_id' => $c->id, 'country_code' => 'SD', 'entry_path' => 'already_shipped', 'status' => 'accepted', 'currency_code' => 'SDG', 'total_minor' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('shipment_tracking_events')->insert(['shipment_id' => $ship, 'type' => 'departed', 'occurred_at' => now(), 'source' => 'manual', 'created_at' => now()]);
        $this->assertDatabaseRefuses(fn () => DB::table('shipment_tracking_events')->update(['note' => 'edited']));
        $this->assertDatabaseRefuses(fn () => DB::table('shipment_tracking_events')->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('shipment_tracking_events')->insert(['shipment_id' => $ship, 'type' => 'teleported', 'occurred_at' => now(), 'source' => 'manual', 'created_at' => now()]));
        $this->assertDatabaseRefuses(fn () => DB::table('shipment_tracking_events')->insert(['shipment_id' => $ship, 'type' => 'other', 'occurred_at' => now(), 'source' => 'gps', 'created_at' => now()]));
    }
}
