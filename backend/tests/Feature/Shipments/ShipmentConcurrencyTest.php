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

/** Step 06: a double-click (or a retry storm) on "accept" still yields exactly ONE shipment. PostgreSQL only; real processes. */
final class ShipmentConcurrencyTest extends TestCase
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

    /** @return array{request: string, quote: string} an ISSUED quote, written directly (the staff steps are covered elsewhere) */
    private function issued(User $customer): array
    {
        $request = (string) Str::uuid();
        $quote = (string) Str::uuid();
        $service = (int) DB::table('services')->where('key', 'sea_freight')->value('id');
        DB::table('shipment_requests')->insert([
            'id' => $request, 'reference' => 'SR-TEST0001', 'customer_id' => $customer->id, 'country_code' => 'SD', 'entry_path' => 'already_purchased',
            'status' => 'quoted', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('shipment_request_services')->insert(['request_id' => $request, 'service_id' => $service, 'created_at' => now()]);
        DB::table('customer_quotes')->insert([
            'id' => $quote, 'reference' => 'QT-TEST0001', 'request_id' => $request, 'customer_id' => $customer->id, 'version' => 1, 'status' => 'draft',
            'currency_code' => 'SDG', 'total_minor' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('customer_quote_lines')->insert(['quote_id' => $quote, 'position' => 1, 'service_id' => $service, 'source' => 'manual', 'description' => '{"en":"x","ar":"س"}', 'amount_minor' => 5000, 'created_at' => now()]);
        DB::table('customer_quotes')->where('id', $quote)->update(['status' => 'issued', 'total_minor' => 5000, 'issued_at' => now(), 'valid_until' => now()->addDays(7)]);

        return ['request' => $request, 'quote' => $quote];
    }

    public function test_concurrent_accepts_create_exactly_one_shipment(): void
    {
        $customer = $this->customer();
        $token = (string) $this->verifyCode($customer->phone, $this->requestCode($customer->phone, 'customer_app'), 'customer_app')->assertOk()->json('data.token');
        $q = $this->issued($customer);

        $job = ['method' => 'POST', 'uri' => "/api/v1/customer/quotes/{$q['quote']}/accept", 'body' => [], 'token' => $token];
        $results = $this->runConcurrently(array_fill(0, 6, $job));

        $this->assertOverlapped($results);
        $codes = array_map(fn ($r) => $r['status'].':'.($r['body']['code'] ?? '-'), $results);
        sort($codes);
        $this->assertSame(array_merge(['200:-'], array_fill(0, 5, '409:quote_not_issued')), $codes);
        $this->assertSame(1, DB::table('shipments')->count());
        $this->assertSame(1, DB::table('customer_quote_decisions')->count());
        $this->assertSame(1, DB::table('charges')->count());
        $this->assertSame(1, DB::table('shipment_status_history')->count());
        $this->assertSame('accepted', DB::table('shipment_requests')->where('id', $q['request'])->value('status'));
    }

    public function test_accept_racing_reject_has_one_winner(): void
    {
        $customer = $this->customer();
        $token = (string) $this->verifyCode($customer->phone, $this->requestCode($customer->phone, 'customer_app'), 'customer_app')->assertOk()->json('data.token');
        $q = $this->issued($customer);

        $accept = ['method' => 'POST', 'uri' => "/api/v1/customer/quotes/{$q['quote']}/accept", 'body' => [], 'token' => $token];
        $reject = ['method' => 'POST', 'uri' => "/api/v1/customer/quotes/{$q['quote']}/reject", 'body' => [], 'token' => $token];
        $results = $this->runConcurrently([$accept, $reject, $accept, $reject]);

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['status'] === 200)));
        $this->assertSame(1, DB::table('customer_quote_decisions')->count());
        $decision = (string) DB::table('customer_quote_decisions')->value('decision');
        $this->assertSame($decision === 'accepted' ? 1 : 0, DB::table('shipments')->count());
        $this->assertSame($decision, DB::table('customer_quotes')->where('id', $q['quote'])->value('status'));
    }
}
