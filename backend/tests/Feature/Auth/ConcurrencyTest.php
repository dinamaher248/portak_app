<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Models\AuthChallenge;
use App\Modules\Auth\Models\OtpChallenge;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\InteractsWithAuth;
use Tests\Support\RunsConcurrentRequests;
use Tests\TestCase;

/**
 * REAL concurrency: each request runs in its own OS process with its own PostgreSQL connection and
 * transaction; a file barrier releases them together. Data is committed for real (no wrapping test
 * transaction, otherwise other processes could not see it), so these tests use DatabaseTruncation.
 *
 * PostgreSQL only. They are skipped on SQLite, which cannot express row locks or concurrent writers.
 */
final class ConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    /** Reference data is seeded by migrations (Step 04), so truncation must leave it alone. */
    /** Seeded catalogue/reference data survives truncation (the migrations seed it once). */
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
        $this->booted = true;
    }

    /** Committed rows must not leak into other test classes that rely on RefreshDatabase transactions. */
    protected function tearDown(): void
    {
        if ($this->booted) {
            DB::statement('TRUNCATE TABLE personal_access_tokens, auth_challenges, otp_challenges, organization_memberships, permission_role, permissions, roles, organizations, users RESTART IDENTITY CASCADE');
            app(\App\Modules\Roles\Services\RoleCatalogSynchronizer::class)->sync();
        }

        parent::tearDown();
    }

    private function wrongCode(string $right): string
    {
        return $right === '000000' ? '111111' : '000000';
    }

    /** @return list<array{method: string, uri: string, body: array<string, mixed>}> */
    private function verifyJobs(string $phone, array $codes, string $audience = 'customer_app'): array
    {
        return array_map(fn (string $code): array => [
            'method' => 'POST',
            'uri' => '/api/v1/auth/otp/verify',
            'body' => ['phone' => $phone, 'code' => $code, 'audience' => $audience, 'device_name' => 'racer'],
        ], $codes);
    }

    /** @return list<array{method: string, uri: string, body: array<string, mixed>}> */
    private function sfJobs(string $uri, string $id, array $proofs): array
    {
        return array_map(fn (string $proof): array => [
            'method' => 'POST',
            'uri' => $uri,
            'body' => ['auth_challenge_id' => $id, 'proof' => $proof],
        ], $proofs);
    }

    private function statuses(array $results): array
    {
        $counts = array_count_values(array_column($results, 'status'));
        ksort($counts); // completion order is nondeterministic; compare by status code only

        return $counts;
    }

    public function test_correct_otp_submitted_concurrently_is_consumed_once_and_issues_one_token(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);

        $results = $this->runConcurrently($this->verifyJobs($user->phone, array_fill(0, 10, $code)));

        $this->assertOverlapped($results);
        $this->assertSame([200 => 1, 422 => 9], $this->statuses($results));
        $this->assertSame(1, PersonalAccessToken::query()->count(), 'exactly one token');
        $this->assertNotNull(OtpChallenge::query()->firstOrFail()->consumed_at);
    }

    public function test_wrong_otp_attempts_race_without_losing_or_exceeding_the_limit(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);

        $results = $this->runConcurrently($this->verifyJobs($user->phone, array_fill(0, 12, $this->wrongCode($code))));

        $this->assertOverlapped($results);
        $row = OtpChallenge::query()->firstOrFail();
        $this->assertSame(5, $row->attempts, 'every counted attempt is real and the limit is never exceeded');
        $this->assertNotNull($row->invalidated_at);
        $this->assertSame(0, PersonalAccessToken::query()->count());

        // The invalidated challenge cannot be restored by a late correct code.
        $this->verifyCode($user->phone, $code)->assertStatus(422);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_one_correct_code_among_many_wrong_ones_yields_at_most_one_token(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);
        $codes = array_merge([$code], array_fill(0, 8, $this->wrongCode($code)));

        $results = $this->runConcurrently($this->verifyJobs($user->phone, $codes));

        $this->assertOverlapped($results);
        $successes = count(array_filter($results, fn ($r) => $r['status'] === 200));
        $this->assertLessThanOrEqual(1, $successes);
        $this->assertSame($successes, PersonalAccessToken::query()->count());
        $this->assertLessThanOrEqual(5, OtpChallenge::query()->firstOrFail()->attempts);
    }

    public function test_concurrent_otp_requests_leave_exactly_one_active_challenge(): void
    {
        $user = $this->customer();
        $jobs = array_fill(0, 10, ['method' => 'POST', 'uri' => '/api/v1/auth/otp/request', 'body' => ['phone' => $user->phone, 'audience' => 'customer_app']]);

        $results = $this->runConcurrently($jobs);

        $this->assertOverlapped($results);
        $this->assertSame([200 => 10], $this->statuses($results), 'every caller gets the same generic response');
        $this->assertSame(
            1,
            OtpChallenge::query()->where('phone', $user->phone)->where('audience', 'customer_app')->whereNull('consumed_at')->whereNull('invalidated_at')->count(),
            'the partial unique index plus row lock allow one active challenge',
        );
    }

    public function test_concurrent_email_otp_requests_leave_exactly_one_active_challenge(): void
    {
        $user = $this->customer(['email' => 'race@example.com']);
        $jobs = [];
        foreach (array_fill(0, 10, 0) as $i => $_) {
            $jobs[] = ['method' => 'POST', 'uri' => '/api/v1/auth/otp/request', 'body' => ['email' => $i % 2 === 0 ? 'race@example.com' : 'RACE@Example.com', 'audience' => 'customer_app']];
        }

        $results = $this->runConcurrently($jobs);

        $this->assertOverlapped($results);
        $this->assertSame([200 => 10], $this->statuses($results));
        $this->assertSame(
            1,
            OtpChallenge::query()->where('email', 'race@example.com')->where('audience', 'customer_app')->whereNull('consumed_at')->whereNull('invalidated_at')->count(),
            'the partial unique email index plus row lock allow one active challenge',
        );
        $this->assertSame(0, OtpChallenge::query()->where('identifier_type', 'phone')->count());
        $this->assertNotNull($user);
    }

    public function test_a_new_request_racing_a_verification_never_resurrects_or_double_issues(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);
        $jobs = array_merge(
            $this->verifyJobs($user->phone, array_fill(0, 4, $code)),
            array_fill(0, 4, ['method' => 'POST', 'uri' => '/api/v1/auth/otp/request', 'body' => ['phone' => $user->phone, 'audience' => 'customer_app']]),
        );

        $results = $this->runConcurrently($jobs);

        $this->assertOverlapped($results);
        $this->assertLessThanOrEqual(1, PersonalAccessToken::query()->count());
        $this->assertLessThanOrEqual(1, OtpChallenge::query()->whereNull('consumed_at')->whereNull('invalidated_at')->count());
        $this->assertSame(0, OtpChallenge::query()->whereNotNull('consumed_at')->whereNotNull('invalidated_at')->count(), 'a consumed challenge is never also superseded');
    }

    public function test_correct_second_factor_proof_submitted_concurrently_issues_exactly_one_token(): void
    {
        $this->bindFakeVerifier();
        $staff = $this->staff();
        [$id, $proof] = $this->startStaffLogin($staff);

        $results = $this->runConcurrently($this->sfJobs('/api/v1/auth/second-factor/verify', $id, array_fill(0, 10, $proof)));

        $this->assertOverlapped($results);
        $this->assertSame([200 => 1, 410 => 9], $this->statuses($results));
        $this->assertSame(1, PersonalAccessToken::query()->count(), 'never two tokens for one challenge');
        $this->assertSame('completed', AuthChallenge::query()->findOrFail($id)->state);
        $this->assertSame(['audience:staff_dashboard', 'second_factor:verified'], PersonalAccessToken::query()->firstOrFail()->abilities);
    }

    public function test_wrong_second_factor_proofs_race_without_exceeding_the_attempt_limit(): void
    {
        $this->bindFakeVerifier();
        [$id, $proof] = $this->startStaffLogin($this->staff());

        $results = $this->runConcurrently($this->sfJobs('/api/v1/auth/second-factor/verify', $id, array_fill(0, 12, 'wrong')));

        $this->assertOverlapped($results);
        $challenge = AuthChallenge::query()->findOrFail($id);
        $this->assertSame(5, $challenge->attempts);
        $this->assertSame('failed', $challenge->state);
        $this->assertSame(0, PersonalAccessToken::query()->count());

        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])->assertStatus(410);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_resend_racing_verification_keeps_the_state_machine_consistent(): void
    {
        $this->bindFakeVerifier();
        [$id, $proof] = $this->startStaffLogin($this->staff());

        $jobs = array_merge(
            $this->sfJobs('/api/v1/auth/second-factor/verify', $id, array_fill(0, 5, $proof)),
            $this->sfJobs('/api/v1/auth/second-factor/resend', $id, array_fill(0, 5, 'unused')),
        );

        $results = $this->runConcurrently($jobs);

        $this->assertOverlapped($results);
        $challenge = AuthChallenge::query()->findOrFail($id);
        $tokens = PersonalAccessToken::query()->count();

        $this->assertLessThanOrEqual(1, $tokens);
        $this->assertLessThanOrEqual(3, $challenge->resends, 'resend limit holds under contention');
        $this->assertLessThanOrEqual(5, $challenge->attempts);
        $this->assertContains($challenge->state, ['pending_second_factor', 'completed', 'failed']);

        if ($tokens === 1) {
            $this->assertSame('completed', $challenge->state, 'a token exists only for a completed challenge');
            $this->assertNull($challenge->verifier_state, 'a late resend must not rewrite state of a completed challenge');
        } else {
            $this->assertNotSame('completed', $challenge->state);
        }

        // Whatever happened, a terminal challenge can never be resent back to life.
        if ($challenge->state !== 'pending_second_factor') {
            $this->postJson('/api/v1/auth/second-factor/resend', ['auth_challenge_id' => $id])->assertStatus(410);
            $this->assertSame($challenge->state, AuthChallenge::query()->findOrFail($id)->state);
        }
    }

    public function test_expiry_racing_verification_never_issues_a_token_for_an_expired_challenge(): void
    {
        $this->bindFakeVerifier();
        [$id, $proof] = $this->startStaffLogin($this->staff());
        AuthChallenge::query()->whereKey($id)->update(['expires_at' => now()->subSecond()]);

        $results = $this->runConcurrently($this->sfJobs('/api/v1/auth/second-factor/verify', $id, array_fill(0, 6, $proof)));

        $this->assertOverlapped($results);
        $this->assertSame([410 => 6], $this->statuses($results));
        $this->assertSame(0, PersonalAccessToken::query()->count());
        $this->assertSame('expired', AuthChallenge::query()->findOrFail($id)->state);
    }

    public function test_distinct_users_do_not_interfere_under_load(): void
    {
        $users = collect(range(1, 4))->map(fn () => $this->customer());
        $codes = [];
        foreach ($users as $u) {
            $codes[$u->phone] = $this->requestCode($u->phone);
        }

        $jobs = [];
        foreach ($users as $u) {
            $jobs = array_merge($jobs, $this->verifyJobs($u->phone, array_fill(0, 3, $codes[$u->phone])));
        }

        $results = $this->runConcurrently($jobs);

        $this->assertOverlapped($results);
        $this->assertSame([200 => 4, 422 => 8], $this->statuses($results));
        $this->assertSame(4, PersonalAccessToken::query()->distinct('tokenable_id')->count('tokenable_id'));
    }
}
