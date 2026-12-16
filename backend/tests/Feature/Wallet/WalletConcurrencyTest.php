<?php

declare(strict_types=1);

namespace Tests\Feature\Wallet;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithAuth;
use Tests\Support\RunsConcurrentRequests;
use Tests\TestCase;

/** Step 08: a double-tap on "approve" or "pay" moves money exactly once. PostgreSQL only; real processes. */
final class WalletConcurrencyTest extends TestCase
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

    /** @return array{customer: User, token: string, charge: string, account: int} an approved charge of 600 and a wallet of 1000 */
    private function fixture(): array
    {
        $customer = $this->customer();
        $request = (string) Str::uuid();
        $quote = (string) Str::uuid();
        $ship = (string) Str::uuid();
        $charge = (string) Str::uuid();
        $service = (int) DB::table('services')->where('key', 'sea_freight')->value('id');
        DB::table('shipment_requests')->insert(['id' => $request, 'reference' => 'SR-W0000001', 'customer_id' => $customer->id, 'country_code' => 'SD', 'entry_path' => 'already_purchased', 'status' => 'quoted', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('customer_quotes')->insert(['id' => $quote, 'reference' => 'QT-W0000001', 'request_id' => $request, 'customer_id' => $customer->id, 'version' => 1, 'status' => 'draft', 'currency_code' => 'SDG', 'total_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $line = (int) DB::table('customer_quote_lines')->insertGetId(['quote_id' => $quote, 'position' => 1, 'service_id' => $service, 'source' => 'manual', 'description' => '{"en":"x"}', 'amount_minor' => 600, 'created_at' => now()]);
        DB::table('customer_quotes')->where('id', $quote)->update(['status' => 'issued', 'total_minor' => 600, 'issued_at' => now(), 'valid_until' => now()->addDay()]);
        DB::table('customer_quotes')->where('id', $quote)->update(['status' => 'accepted']);
        DB::table('shipments')->insert(['id' => $ship, 'tracking_number' => 'PK-WALL0001', 'request_id' => $request, 'quote_id' => $quote, 'customer_id' => $customer->id, 'country_code' => 'SD', 'entry_path' => 'already_purchased', 'status' => 'accepted', 'currency_code' => 'SDG', 'total_minor' => 600, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('charges')->insert(['id' => $charge, 'shipment_id' => $ship, 'quote_line_id' => $line, 'service_id' => $service, 'description' => '{"en":"x"}', 'amount_minor' => 600, 'currency_code' => 'SDG', 'status' => 'proposed', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('charge_approvals')->insert(['charge_id' => $charge, 'customer_id' => $customer->id, 'amount_minor' => 600, 'currency_code' => 'SDG', 'approved_at' => now()]);
        DB::table('charges')->where('id', $charge)->update(['status' => 'approved', 'approved_at' => now()]);
        $account = (int) DB::table('wallet_accounts')->insertGetId(['owner_user_id' => $customer->id, 'currency_code' => 'SDG', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('wallet_ledger_entries')->insert(['wallet_account_id' => $account, 'direction' => 'credit', 'amount_minor' => 1000, 'currency_code' => 'SDG', 'kind' => 'deposit', 'idempotency_key' => 'dep:seed', 'created_at' => now()]);

        return ['customer' => $customer, 'token' => (string) $this->verifyCode($customer->phone, $this->requestCode($customer->phone, 'customer_app'), 'customer_app')->assertOk()->json('data.token'), 'charge' => $charge, 'account' => $account];
    }

    public function test_concurrent_pay_requests_share_one_pending_request(): void
    {
        $f = $this->fixture();
        $results = $this->runConcurrently(array_fill(0, 6, ['method' => 'POST', 'uri' => "/api/v1/customer/charges/{$f['charge']}/pay", 'body' => [], 'token' => $f['token']]));
        $this->assertOverlapped($results);
        $this->assertSame(1, DB::table('wallet_deduction_requests')->where('status', 'pending')->count());
        $ids = array_unique(array_map(fn ($r) => $r['body']['data']['id'] ?? $r['status'], $results));
        $this->assertCount(1, $ids, 'every caller got the same request');
    }

    public function test_concurrent_approvals_debit_exactly_once(): void
    {
        $f = $this->fixture();
        $c = $f['customer'];
        $req = $this->withToken($f['token'])->postJson("/api/v1/customer/charges/{$f['charge']}/pay")->assertStatus(201);
        $id = (string) $req->json('data.id');
        $hash = (string) $req->json('data.payload_hash');
        $this->app['auth']->forgetGuards();
        $this->withToken($f['token'])->postJson("/api/v1/customer/wallet/deduction-requests/{$id}/otp")->assertStatus(202);
        $code = $this->sender->lastCode((string) $c->phone);
        $body = ['auth' => ['method' => 'otp', 'code' => $code], 'payload_hash' => $hash];

        // five taps with ONE key and two with another key, all at once
        $jobs = [];
        foreach (['tap-key-0001', 'tap-key-0001', 'tap-key-0001', 'tap-key-0001', 'tap-key-0001', 'other-key-02', 'other-key-02'] as $key) {
            $jobs[] = ['method' => 'POST', 'uri' => "/api/v1/customer/wallet/deduction-requests/{$id}/approve", 'body' => $body, 'token' => $f['token'], 'idempotency_key' => $key];
        }
        $results = $this->runConcurrently($jobs);
        $this->assertOverlapped($results);

        $this->assertSame(1, DB::table('wallet_ledger_entries')->where('kind', 'deduction')->count(), 'one debit, whatever the taps');
        $this->assertSame(1, DB::table('payments')->count());
        $this->assertSame(400, (int) DB::table('wallet_balances')->where('wallet_account_id', $f['account'])->value('balance_minor'));
        $this->assertSame('paid', DB::table('charges')->where('id', $f['charge'])->value('status'));
        $ok = array_filter($results, fn ($r) => $r['status'] === 200);
        $this->assertNotEmpty($ok);
        foreach ($results as $r) {
            $this->assertContains($r['status'], [200, 409], 'only success, replay or "already used": '.json_encode($r['body']));
        }
        $this->artisan('portak:wallet:reconcile')->assertExitCode(0);
    }
}
