<?php

declare(strict_types=1);

namespace Tests\Feature\Shipments;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithAuth;
use Tests\Support\RunsConcurrentRequests;
use Tests\TestCase;

/** Step 07: a double-tap on "accept" (company or driver) is applied exactly once. PostgreSQL only; real processes. */
final class TransportConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    protected array $exceptTables = ['countries', 'currencies', 'services', 'service_entry_paths', 'form_definitions', 'form_versions', 'form_sections', 'form_fields', 'form_field_options', 'form_conditions', 'form_file_requirements', 'service_form_bindings'];
    use InteractsWithAuth;
    use RunsConcurrentRequests;

    private bool $booted = false;

    protected function setUp(): void
    {
        $driver = $_SERVER['DB_CONNECTION'] ?? $_ENV['DB_CONNECTION'] ?? (getenv('DB_CONNECTION') ?: '');
        if ($driver !== 'pgsql') {
            $this->markTestSkipped('Concurrency tests need PostgreSQL (set DB_CONNECTION=pgsql).');
        }

        parent::setUp();
        $this->setUpAuth();
        config(['portak_auth.issuable_audiences' => Audience::values()]);
        $this->booted = true;
    }

    protected function tearDown(): void
    {
        if ($this->booted) {
            DB::statement('TRUNCATE TABLE personal_access_tokens, auth_challenges, otp_challenges, organization_memberships, permission_role, permissions, roles, organizations, users RESTART IDENTITY CASCADE');
            app(\App\Modules\Roles\Services\RoleCatalogSynchronizer::class)->sync();
        }

        parent::tearDown();
    }

    private function token(User $u, string $audience): string
    {
        return (string) $this->verifyCode($u->phone, $this->requestCode($u->phone, $audience), $audience)->assertOk()->json('data.token');
    }

    /** @return array{job: string, ship: string, org: int, owner: User, driverUser: User, driver: int, vehicle: int} a job in the warehouse stage, offered to the company */
    private function offeredJob(bool $accepted): array
    {
        $customer = $this->customer();
        $company = $this->organization('transport_company');
        $owner = $this->grant(User::factory()->create(), 'transport_owner', $company);
        $driverUser = $this->grant(User::factory()->create(), 'driver', $company);
        $request = (string) Str::uuid();
        $quote = (string) Str::uuid();
        $ship = (string) Str::uuid();
        $job = (string) Str::uuid();
        $service = (int) DB::table('services')->where('key', 'inland_transport')->value('id');
        DB::table('shipment_requests')->insert(['id' => $request, 'reference' => 'SR-C0000001', 'customer_id' => $customer->id, 'country_code' => 'SD', 'entry_path' => 'already_purchased', 'status' => 'quoted', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('customer_quotes')->insert(['id' => $quote, 'reference' => 'QT-C0000001', 'request_id' => $request, 'customer_id' => $customer->id, 'version' => 1, 'status' => 'draft', 'currency_code' => 'SDG', 'total_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('customer_quote_lines')->insert(['quote_id' => $quote, 'position' => 1, 'service_id' => $service, 'source' => 'manual', 'description' => '{"en":"x"}', 'amount_minor' => 100, 'created_at' => now()]);
        DB::table('customer_quotes')->where('id', $quote)->update(['status' => 'issued', 'total_minor' => 100, 'issued_at' => now(), 'valid_until' => now()->addDay()]);
        DB::table('customer_quotes')->where('id', $quote)->update(['status' => 'accepted']);
        DB::table('shipments')->insert(['id' => $ship, 'tracking_number' => 'PK-CONC0001', 'request_id' => $request, 'quote_id' => $quote, 'customer_id' => $customer->id, 'country_code' => 'SD', 'entry_path' => 'already_purchased', 'status' => 'in_warehouse', 'currency_code' => 'SDG', 'total_minor' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('shipment_services')->insert(['shipment_id' => $ship, 'service_id' => $service, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('transport_jobs')->insert(['id' => $job, 'shipment_id' => $ship, 'status' => $accepted ? 'awaiting_driver_assignment' : 'offered', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('transport_job_offers')->insert(['job_id' => $job, 'organization_id' => $company->id, 'sequence_no' => 1, 'status' => $accepted ? 'company_accepted' : 'pending', 'offered_by' => $owner->id, 'offered_at' => now(), 'driver_assignment_deadline_at' => $accepted ? now()->addHour() : null, 'created_at' => now(), 'updated_at' => now()]);
        $driver = (int) DB::table('transport_drivers')->insertGetId(['organization_id' => $company->id, 'user_id' => $driverUser->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $vehicle = (int) DB::table('vehicles')->insertGetId(['organization_id' => $company->id, 'plate_number' => 'C-1', 'type' => 'truck', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        return ['job' => $job, 'ship' => $ship, 'org' => $company->id, 'owner' => $owner, 'driverUser' => $driverUser, 'driver' => $driver, 'vehicle' => $vehicle];
    }

    public function test_concurrent_company_accepts_apply_once(): void
    {
        $f = $this->offeredJob(false);
        $token = $this->token($f['owner'], 'transport_portal');
        $results = $this->runConcurrently(array_fill(0, 6, ['method' => 'POST', 'uri' => "/api/v1/transport/jobs/{$f['job']}/accept", 'body' => [], 'token' => $token]));

        $this->assertOverlapped($results);
        $codes = array_map(fn ($r) => $r['status'].':'.($r['body']['code'] ?? '-'), $results);
        sort($codes);
        $this->assertSame(array_merge(['200:-'], array_fill(0, 5, '409:offer_not_pending')), $codes);
        $this->assertSame(1, DB::table('transport_job_offers')->where('status', 'company_accepted')->count());
        $this->assertSame('awaiting_driver_assignment', DB::table('transport_jobs')->where('id', $f['job'])->value('status'));
    }

    public function test_concurrent_assignments_and_driver_answers_apply_once(): void
    {
        $f = $this->offeredJob(true);
        $owner = $this->token($f['owner'], 'transport_portal');
        $results = $this->runConcurrently(array_fill(0, 6, ['method' => 'POST', 'uri' => "/api/v1/transport/jobs/{$f['job']}/assign", 'body' => ['driver_id' => $f['driver'], 'vehicle_id' => $f['vehicle']], 'token' => $owner]));
        $this->assertOverlapped($results);
        $codes = array_map(fn ($r) => (string) $r['status'], $results);
        sort($codes);
        $this->assertSame(array_merge(['201'], array_fill(0, 5, '409')), $codes);
        $this->assertSame(1, DB::table('trips')->count());

        $trip = (string) DB::table('trips')->value('id');
        $driver = $this->token($f['driverUser'], 'driver_app');
        $answers = $this->runConcurrently(array_fill(0, 6, ['method' => 'POST', 'uri' => "/api/v1/driver/trips/{$trip}/accept", 'body' => [], 'token' => $driver]));
        $this->assertOverlapped($answers);
        $codes = array_map(fn ($r) => $r['status'].':'.($r['body']['code'] ?? '-'), $answers);
        sort($codes);
        $this->assertSame(array_merge(['200:-'], array_fill(0, 5, '409:trip_not_awaiting_response')), $codes);
        $this->assertSame(1, DB::table('trip_driver_responses')->count());
        $this->assertSame(1, DB::table('shipment_status_history')->where('shipment_id', $f['ship'])->where('to_status', 'transport_assigned')->count());
        $this->assertSame('transport_assigned', DB::table('shipments')->where('id', $f['ship'])->value('status'));
    }
}
