<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithAuth;
use Tests\Support\RunsConcurrentRequests;
use Tests\TestCase;

/** Step 09: a China Partner double-clicking or racing itself never corrupts a sourcing job. PostgreSQL only; real processes. */
final class SourcingConcurrencyTest extends TestCase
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
            DB::statement('TRUNCATE TABLE fee_rules RESTART IDENTITY CASCADE');
            app(\App\Modules\Roles\Services\RoleCatalogSynchronizer::class)->sync();
        }

        parent::tearDown();
    }

    /** @return array{0: string, 1: string} partner token, assignment id */
    private function offeredJob(): array
    {
        $org = $this->organization('china_partner', 'active', 'Partner');
        $user = $this->grant(\App\Models\User::factory()->create(), 'china_partner_admin', $org);
        $token = (string) $this->verifyCode($user->phone, $this->requestCode($user->phone, 'china_partner_portal'), 'china_partner_portal')->assertOk()->json('data.token');
        $customer = $this->customer();
        $request = (string) Str::uuid();
        DB::table('shipment_requests')->insert(['id' => $request, 'reference' => 'SR-CONC0001', 'customer_id' => $customer->id, 'country_code' => 'SD', 'entry_path' => 'new_importer', 'status' => 'in_review', 'created_at' => now(), 'updated_at' => now()]);
        $sourcing = (string) Str::uuid();
        DB::table('sourcing_requests')->insert(['id' => $sourcing, 'reference' => 'SO-CONC0001', 'request_id' => $request, 'spec' => '{}', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $assignment = (string) Str::uuid();
        DB::table('sourcing_assignments')->insert(['id' => $assignment, 'sourcing_request_id' => $sourcing, 'partner_organization_id' => $org->id, 'status' => 'offered', 'assigned_by' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return [$token, $assignment];
    }

    public function test_concurrent_accepts_have_exactly_one_winner(): void
    {
        [$token, $job] = $this->offeredJob();
        $results = $this->runConcurrently(array_fill(0, 6, ['method' => 'POST', 'uri' => "/api/v1/china/jobs/{$job}/advance", 'body' => [], 'token' => $token]));

        $this->assertOverlapped($results);
        $codes = array_map(fn ($r) => $r['status'], $results);
        sort($codes);
        $this->assertSame([200, 409, 409, 409, 409, 409], $codes);
        $this->assertSame('accepted', DB::table('sourcing_assignments')->where('id', $job)->value('status'));
    }

    public function test_concurrent_quotations_are_serialised_into_distinct_versions_with_one_live(): void
    {
        [$token, $job] = $this->offeredJob();
        DB::table('sourcing_assignments')->where('id', $job)->update(['status' => 'accepted']);
        $body = ['currency' => 'CNY', 'valid_until' => now()->addDays(10)->toDateString(), 'items' => [['kind' => 'goods', 'description' => 'LED', 'amount_minor' => 1000]]];
        $results = $this->runConcurrently(array_fill(0, 6, ['method' => 'POST', 'uri' => "/api/v1/china/jobs/{$job}/quotations", 'body' => $body, 'token' => $token]));

        $this->assertOverlapped($results);
        $this->assertSame(array_fill(0, 6, 201), array_map(fn ($r) => $r['status'], $results));
        $this->assertSame([1, 2, 3, 4, 5, 6], DB::table('sourcing_quotations')->where('assignment_id', $job)->orderBy('version')->pluck('version')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1, DB::table('sourcing_quotations')->where('assignment_id', $job)->where('status', 'submitted')->count());
        $this->assertSame(6, DB::table('sourcing_quotations')->where('assignment_id', $job)->whereNotNull('sealed_at')->count());
        $this->assertSame('quoted', DB::table('sourcing_assignments')->where('id', $job)->value('status'));
    }
}
