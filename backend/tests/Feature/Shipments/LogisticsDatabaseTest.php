<?php

declare(strict_types=1);

namespace Tests\Feature\Shipments;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\InteractsWithRuntimeRole;

/** Step 07: the database itself protects the transport and clearance records and their tenant boundaries (PostgreSQL). */
final class LogisticsDatabaseTest extends AuthzTestCase
{
    use InteractsWithRuntimeRole;

    private function shipment(int $customerId): string
    {
        $request = (string) Str::uuid();
        $quote = (string) Str::uuid();
        $id = (string) Str::uuid();
        DB::table('shipment_requests')->insert(['id' => $request, 'reference' => 'SR-'.Str::upper(Str::random(8)), 'customer_id' => $customerId, 'country_code' => 'SD', 'entry_path' => 'already_purchased', 'status' => 'quoted', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('customer_quotes')->insert(['id' => $quote, 'reference' => 'QT-'.Str::upper(Str::random(8)), 'request_id' => $request, 'customer_id' => $customerId, 'version' => 1, 'status' => 'draft', 'currency_code' => 'SDG', 'total_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('customer_quote_lines')->insert(['quote_id' => $quote, 'position' => 1, 'service_id' => (int) DB::table('services')->where('key', 'sea_freight')->value('id'), 'source' => 'manual', 'description' => '{"en":"x"}', 'amount_minor' => 100, 'created_at' => now()]);
        DB::table('customer_quotes')->where('id', $quote)->update(['status' => 'issued', 'total_minor' => 100, 'issued_at' => now(), 'valid_until' => now()->addDay()]);
        DB::table('customer_quotes')->where('id', $quote)->update(['status' => 'accepted']);
        DB::table('shipments')->insert(['id' => $id, 'tracking_number' => 'PK-'.Str::upper(Str::random(8)), 'request_id' => $request, 'quote_id' => $quote, 'customer_id' => $customerId, 'country_code' => 'SD', 'entry_path' => 'already_purchased', 'status' => 'in_warehouse', 'currency_code' => 'SDG', 'total_minor' => 100, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function job(string $shipment): string
    {
        $id = (string) Str::uuid();
        DB::table('transport_jobs')->insert(['id' => $id, 'shipment_id' => $shipment, 'status' => 'pending_offer', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function offer(string $job, int $org, int $seq, string $status = 'pending'): int
    {
        return (int) DB::table('transport_job_offers')->insertGetId(['job_id' => $job, 'organization_id' => $org, 'sequence_no' => $seq, 'status' => $status, 'offered_by' => 1, 'offered_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{0: int, 1: int} driver id, vehicle id */
    private function fleet(int $org): array
    {
        $u = User::factory()->create();
        $d = (int) DB::table('transport_drivers')->insertGetId(['organization_id' => $org, 'user_id' => $u->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $v = (int) DB::table('vehicles')->insertGetId(['organization_id' => $org, 'plate_number' => 'P-'.Str::random(5), 'type' => 'truck', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        return [$d, $v];
    }

    private function trip(string $job, int $offer, int $org, int $driver, int $vehicle, string $status = 'pending_driver_response'): string
    {
        $id = (string) Str::uuid();
        DB::table('trips')->insert(['id' => $id, 'organization_id' => $org, 'job_id' => $job, 'offer_id' => $offer, 'vehicle_id' => $vehicle, 'driver_id' => $driver, 'status' => $status, 'assigned_by' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_the_database_session_is_pinned_to_utc(): void
    {
        $this->requirePostgres();
        // A server or database configured with a local zone (e.g. UTC+2) must not shift timestamptz values written from PHP.
        $this->assertSame('UTC', DB::selectOne('SHOW timezone')->TimeZone);
        $at = now()->addMinutes(5);
        DB::table('transport_settings')->insert(['id' => 1, 'driver_assignment_minutes' => 5, 'created_at' => $at, 'updated_at' => $at]);
        $this->assertEqualsWithDelta(0, abs(\Illuminate\Support\Carbon::parse((string) DB::table('transport_settings')->value('created_at'))->diffInSeconds($at, false)), 2);
        $this->assertEqualsWithDelta(300, now()->diffInSeconds(DB::selectOne('select created_at as t from transport_settings')->t, false), 5);
    }

    public function test_offers_and_trips_obey_their_state_machines_and_uniqueness(): void
    {
        $this->requirePostgres();
        $a = $this->organization('transport_company', 'active', 'A');
        $b = $this->organization('transport_company', 'active', 'B');
        $job = $this->job($this->shipment($this->customer()->id));

        $first = $this->offer($job, $a->id, 1);
        $this->assertDatabaseRefuses(fn () => $this->offer($job, $b->id, 2), 'only one pending offer per job');
        $this->assertDatabaseRefuses(fn () => $this->offer($job, $a->id, 1, 'declined'), 'sequence numbers are unique per job');
        $this->assertDatabaseRefuses(fn () => DB::table('transport_job_offers')->where('id', $first)->update(['organization_id' => $b->id]), 'an offer keeps its company');
        DB::table('transport_job_offers')->where('id', $first)->update(['status' => 'company_accepted']);
        $this->assertDatabaseRefuses(fn () => DB::table('transport_job_offers')->where('id', $first)->update(['status' => 'pending']), 'an answered offer never reopens');
        $this->assertDatabaseRefuses(fn () => DB::table('transport_job_offers')->where('id', $first)->update(['status' => 'declined']), 'accepted cannot become declined');
        $this->assertDatabaseRefuses(fn () => $this->offer($job, $b->id, 2, 'company_accepted'), 'only one accepted offer per job');

        [$dA, $vA] = $this->fleet($a->id);
        [$dB, $vB] = $this->fleet($b->id);
        $this->assertDatabaseRefuses(fn () => $this->trip($job, $first, $a->id, $dB, $vA), 'a driver of another company');
        $this->assertDatabaseRefuses(fn () => $this->trip($job, $first, $a->id, $dA, $vB), 'a vehicle of another company');
        $t = $this->trip($job, $first, $a->id, $dA, $vA);
        $this->assertDatabaseRefuses(fn () => $this->trip($job, $first, $a->id, $dA, $vA), 'one active trip per job');
        $this->assertDatabaseRefuses(fn () => DB::table('trips')->where('id', $t)->update(['driver_id' => $dB]), 'the driver of a trip is immutable');
        DB::table('trips')->where('id', $t)->update(['status' => 'driver_rejected']);
        $this->assertDatabaseRefuses(fn () => DB::table('trips')->where('id', $t)->update(['status' => 'driver_accepted']), 'a rejected trip is final');
        $this->trip($job, $first, $a->id, $dA, $vA); // a rejected trip frees the slot for a new assignment

        DB::table('trip_driver_responses')->insert(['trip_id' => $t, 'driver_id' => $dA, 'response' => 'rejected', 'created_at' => now()]);
        $this->assertDatabaseRefuses(fn () => DB::table('trip_driver_responses')->update(['reason' => 'edit']), 'driver responses are append-only');
        $this->assertDatabaseRefuses(fn () => DB::table('trip_driver_responses')->delete(), 'driver responses are append-only');
        $this->assertDatabaseRefuses(fn () => DB::table('transport_settings')->insert(['id' => 2, 'driver_assignment_minutes' => 5, 'created_at' => now(), 'updated_at' => now()]), 'a single settings row');
        $this->assertDatabaseRefuses(fn () => DB::table('transport_settings')->insert(['id' => 1, 'driver_assignment_minutes' => 0, 'created_at' => now(), 'updated_at' => now()]), 'minutes must be positive');
    }

    public function test_clearance_records_are_guarded(): void
    {
        $this->requirePostgres();
        $customer = $this->customer();
        $office = $this->organization('customs_office');
        $ship = $this->shipment($customer->id);
        $case = (string) Str::uuid();
        DB::table('clearance_cases')->insert(['id' => $case, 'shipment_id' => $ship, 'customer_id' => $customer->id, 'status' => 'awaiting_assignment', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertDatabaseRefuses(fn () => DB::table('clearance_cases')->insert(['id' => (string) Str::uuid(), 'shipment_id' => $ship, 'customer_id' => $customer->id, 'status' => 'awaiting_assignment', 'created_at' => now(), 'updated_at' => now()]), 'one case per shipment');
        $this->assertDatabaseRefuses(fn () => DB::table('clearance_cases')->where('id', $case)->update(['status' => 'bogus']), 'status is a closed list');
        $this->assertDatabaseRefuses(fn () => DB::table('clearance_cases')->where('id', $case)->update(['customer_id' => $this->customer()->id]), 'the customer of a case is immutable');

        $file = (string) Str::uuid();
        DB::table('stored_files')->insert(['id' => $file, 'organization_id' => null, 'owner_user_id' => $customer->id, 'purpose' => 'clearance_document', 'disk' => 'x', 'path' => 'p/'.$file, 'original_name' => 'a.png', 'mime' => 'image/png', 'size' => 10, 'sha256' => str_repeat('a', 64), 'status' => 'available', 'created_at' => now(), 'updated_at' => now()]);
        $doc = (int) DB::table('clearance_documents')->insertGetId(['case_id' => $case, 'kind' => 'packing_list', 'file_id' => $file, 'status' => 'pending', 'uploaded_by' => $customer->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertDatabaseRefuses(fn () => DB::table('clearance_documents')->where('id', $doc)->update(['kind' => 'other']), 'a document keeps its kind');
        DB::table('clearance_documents')->where('id', $doc)->update(['status' => 'rejected']);
        $this->assertDatabaseRefuses(fn () => DB::table('clearance_documents')->where('id', $doc)->update(['status' => 'accepted']), 'a rejected document is final');

        DB::table('clearance_duty_assessments')->insert(['case_id' => $case, 'currency_code' => 'SDG', 'total_minor' => 5, 'breakdown' => '[]', 'assessed_by' => 1, 'created_at' => now()]);
        $this->assertDatabaseRefuses(fn () => DB::table('clearance_duty_assessments')->update(['total_minor' => 1]), 'assessments are append-only');
        $this->assertDatabaseRefuses(fn () => DB::table('clearance_duty_assessments')->delete(), 'assessments are append-only');

        DB::table('clearance_cases')->where('id', $case)->update(['status' => 'cleared']);
        $this->assertDatabaseRefuses(fn () => DB::table('clearance_cases')->where('id', $case)->update(['status' => 'in_review']), 'a cleared case is final');

        $licence = ['organization_id' => $office->id, 'holder_user_id' => $customer->id, 'licence_no' => 'N-1', 'issuing_authority' => 'SCA', 'country_code' => 'SD', 'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31', 'status' => 'active', 'source' => 'own', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()];
        DB::table('customs_licences')->insert($licence);
        $this->assertDatabaseRefuses(fn () => DB::table('customs_licences')->insert($licence), 'licence numbers are unique per country');
        $this->assertDatabaseRefuses(fn () => DB::table('customs_licences')->insert(['licence_no' => 'N-2', 'valid_to' => '2025-01-01'] + $licence), 'a licence cannot end before it starts');
    }

    public function test_row_level_security_isolates_companies_offices_and_customers(): void
    {
        $this->requirePostgres();
        $alice = $this->customer();
        $bob = $this->customer();
        $a = $this->organization('transport_company', 'active', 'A');
        $b = $this->organization('transport_company', 'active', 'B');
        $o1 = $this->organization('customs_office', 'active', 'O1');
        $o2 = $this->organization('customs_office', 'active', 'O2');
        $x = $this->organization('china_partner', 'active', 'X');

        $shipA = $this->shipment($alice->id);
        $shipB = $this->shipment($bob->id);
        $jobA = $this->job($shipA);
        $jobB = $this->job($shipB);
        $offerA = $this->offer($jobA, $a->id, 1);
        $this->offer($jobB, $b->id, 1);
        [$dA, $vA] = $this->fleet($a->id);
        $this->fleet($b->id);
        $this->trip($jobA, $offerA, $a->id, $dA, $vA);
        foreach ([[$shipA, $alice, $o1], [$shipB, $bob, $o2]] as [$s, $u, $o]) {
            DB::table('clearance_cases')->insert(['id' => (string) Str::uuid(), 'shipment_id' => $s, 'customer_id' => $u->id, 'organization_id' => $o->id, 'status' => 'awaiting_documents', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->useRuntimeRole();
        $count = fn (string $t): int => (int) DB::table($t)->count();
        $see = fn (array $ctx, string $t): int => $this->withRls($ctx, fn () => $count($t));

        foreach (['transport_jobs' => [1, 1, 0, 2], 'transport_job_offers' => [1, 1, 0, 2], 'vehicles' => [1, 1, 0, 2], 'transport_drivers' => [1, 1, 0, 2], 'trips' => [1, 0, 0, 1]] as $table => [$forA, $forB, $none, $platform]) {
            $this->assertSame($none, $see([], $table), "{$table}: no context");
            $this->assertSame($forA, $see(['app.current_org' => (string) $a->id], $table), "{$table}: company A");
            $this->assertSame($forB, $see(['app.current_org' => (string) $b->id], $table), "{$table}: company B");
            $this->assertSame($platform, $see(['app.platform_access' => 'on'], $table), "{$table}: platform");
        }
        $this->assertSame(1, $see(['app.current_org' => (string) $o1->id], 'clearance_cases'));
        $this->assertSame(1, $see(['app.current_user' => (string) $alice->id], 'clearance_cases'));
        $this->assertSame(0, $see(['app.current_org' => (string) $a->id], 'clearance_cases'));
        $this->assertSame(0, $see([], 'clearance_cases'));
        $this->assertSame(2, $see(['app.platform_access' => 'on'], 'clearance_cases'));

        // The company that holds the job reaches ITS shipment (to move its stage) and nobody else's.
        $this->assertSame(1, $see(['app.current_org' => (string) $a->id], 'shipments'));
        $this->assertSame(1, $see(['app.current_org' => (string) $o2->id], 'shipments'));
        $this->assertSame([$shipA], $this->withRls(['app.current_org' => (string) $o1->id], fn () => DB::table('shipments')->pluck('id')->all()));
        $this->assertSame(0, $see(['app.current_org' => (string) $x->id], 'shipments'));

        // A company cannot offer itself a job.
        $this->assertDatabaseRefuses(fn () => $this->withRls(['app.current_org' => (string) $a->id], fn () => $this->offer($jobB, $a->id, 9)), 'offers are written by platform staff only');
    }
}
