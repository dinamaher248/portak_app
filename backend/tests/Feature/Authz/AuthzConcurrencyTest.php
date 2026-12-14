<?php

declare(strict_types=1);

namespace Tests\Feature\Authz;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Models\OrganizationMembership;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\InteractsWithAuth;
use Tests\Support\RunsConcurrentRequests;
use Tests\TestCase;

/**
 * REAL concurrency for the 02B guarantees: every job is its own OS process with its own PostgreSQL connection,
 * released together by a file barrier (see RunsConcurrentRequests). Data is really committed, hence
 * DatabaseTruncation. PostgreSQL only; skipped on SQLite.
 */
final class AuthzConcurrencyTest extends TestCase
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

    /** @return array{method: string, uri: string, body: array<string, mixed>} */
    private function http(string $method, string $uri, array $body = []): array
    {
        return ['method' => $method, 'uri' => $uri, 'body' => $body];
    }

    /** @return array<string, mixed> */
    private function service(string $action, array $params): array
    {
        return ['kind' => 'service', 'action' => $action, 'params' => $params, 'method' => '', 'uri' => '', 'body' => []];
    }

    private function codes(array $results): array
    {
        $out = array_map(fn ($r) => $r['status'].':'.($r['body']['code'] ?? '-'), $results);
        sort($out);

        return $out;
    }

    private function login(User $user, string $audience): string
    {
        return (string) $this->verifyCode($user->phone, $this->requestCode($user->phone, $audience), $audience)->assertOk()->json('data.token');
    }

    public function test_identical_concurrent_grants_create_exactly_one_live_membership(): void
    {
        $org = $this->organization();
        $user = User::factory()->create();
        $job = $this->service('grant', ['user_id' => $user->id, 'role_key' => 'transport_owner', 'organization_id' => $org->id]);

        $results = $this->runConcurrently(array_fill(0, 8, $job));

        $this->assertOverlapped($results);
        $this->assertSame(array_merge(['201:-'], array_fill(0, 7, '409:membership_exists')), $this->codes($results));
        $this->assertSame(1, OrganizationMembership::query()->where('user_id', $user->id)->count());
    }

    public function test_the_request_transaction_really_commits_and_leaves_no_rls_setting_on_the_connection(): void
    {
        // No wrapping test transaction here (DatabaseTruncation): COMMIT must clear every transaction-local setting.
        \Illuminate\Support\Facades\Route::middleware(['api', 'auth:sanctum', 'token.audience:customer_app', 'account.active', 'rls.session', 'acting.organization'])
            ->get('/api/_p/rls-level', fn () => ['level' => DB::transactionLevel(), 'user' => DB::selectOne("select current_setting('app.current_user', true) as u")->u]);
        $token = $this->login($this->customer(), 'customer_app');

        $this->app['auth']->forgetGuards();
        $response = $this->withToken($token)->getJson('/api/_p/rls-level')->assertOk();

        $this->assertSame(1, $response->json('level'), 'the request ran in ONE real transaction');
        $this->assertGreaterThan(0, (int) $response->json('user'));
        $this->assertSame(0, DB::transactionLevel());
        $leftover = DB::selectOne("select current_setting('app.current_user', true) as u, current_setting('app.platform_access', true) as p")
        ;
        $this->assertContains($leftover->u, ['', null], 'COMMIT cleared app.current_user');
        $this->assertContains($leftover->p, ['', null], 'COMMIT cleared app.platform_access');
    }

    public function test_identical_concurrent_platform_grants_are_also_deduplicated(): void
    {
        $user = User::factory()->create();
        $job = $this->service('grant', ['user_id' => $user->id, 'role_key' => 'finance']);

        $results = $this->runConcurrently(array_fill(0, 8, $job));

        $this->assertOverlapped($results);
        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['status'] === 201)));
        $this->assertSame(1, OrganizationMembership::query()->where('user_id', $user->id)->whereNull('organization_id')->count(), 'NULL-organisation rows are covered by the expression index');
    }

    public function test_concurrent_revokes_of_one_membership_succeed_once(): void
    {
        $org = $this->organization();
        $user = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $id = OrganizationMembership::query()->where('user_id', $user->id)->value('id');

        $results = $this->runConcurrently(array_fill(0, 6, $this->service('revoke_membership', ['membership_id' => $id])));

        $this->assertOverlapped($results);
        $this->assertSame(array_merge(['200:-'], array_fill(0, 5, '409:already_revoked')), $this->codes($results));
        $this->assertSame('revoked', OrganizationMembership::query()->findOrFail($id)->status);
    }

    public function test_grant_racing_revoke_never_leaves_two_live_rows_and_keeps_history(): void
    {
        $org = $this->organization();
        $user = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $id = OrganizationMembership::query()->where('user_id', $user->id)->value('id');

        $jobs = array_merge(
            array_fill(0, 3, $this->service('revoke_membership', ['membership_id' => $id])),
            array_fill(0, 3, $this->service('grant', ['user_id' => $user->id, 'role_key' => 'transport_owner', 'organization_id' => $org->id])),
        );
        $results = $this->runConcurrently($jobs);

        $this->assertOverlapped($results);
        $live = OrganizationMembership::query()->where('user_id', $user->id)->where('status', '<>', 'revoked')->count();
        $this->assertLessThanOrEqual(1, $live);
        $this->assertSame('revoked', OrganizationMembership::query()->findOrFail($id)->status);
        $this->assertSame(1, count(array_filter(array_slice($results, 0, 3), fn ($r) => $r['status'] === 200)), 'exactly one revoke wins');
        // history rows: the original + at most one re-grant
        $this->assertLessThanOrEqual(2, OrganizationMembership::query()->where('user_id', $user->id)->count());
    }

    public function test_context_switch_racing_a_revoke_never_leaves_a_selection_without_a_live_membership(): void
    {
        $a = $this->organization('transport_company', 'active', 'A');
        $b = $this->organization('transport_company', 'active', 'B');
        $user = $this->grant($this->grant(User::factory()->create(), 'transport_owner', $a), 'transport_owner', $b);
        $token = $this->login($user, 'transport_portal');
        $membershipB = OrganizationMembership::query()->where('user_id', $user->id)->where('organization_id', $b->id)->value('id');

        $jobs = array_merge(
            array_map(fn () => ['token' => $token] + $this->http('PUT', '/api/v1/auth/acting-organization', ['organization_id' => $b->id]), range(1, 5)),
            [$this->service('revoke_membership', ['membership_id' => $membershipB])],
        );
        $results = $this->runConcurrently($jobs);

        $this->assertOverlapped($results);
        $acting = DB::table('personal_access_tokens')->value('acting_organization_id');
        $this->assertNotSame($b->id, $acting, 'after the revoke committed, the token may not keep selecting B');
        $this->assertSame('revoked', OrganizationMembership::query()->findOrFail($membershipB)->status);
    }

    public function test_organisation_suspension_racing_switches_leaves_no_token_acting_in_it(): void
    {
        $a = $this->organization('transport_company', 'active', 'A');
        $b = $this->organization('transport_company', 'active', 'B');
        $actor = $this->staff([], 'super_admin');
        $user = $this->grant($this->grant(User::factory()->create(), 'transport_owner', $a), 'transport_owner', $b);
        $token = $this->login($user, 'transport_portal');

        $jobs = array_merge(
            array_map(fn () => ['token' => $token] + $this->http('PUT', '/api/v1/auth/acting-organization', ['organization_id' => $b->id]), range(1, 5)),
            [$this->service('transition_org', ['organization_id' => $b->id, 'to' => 'suspended', 'actor_id' => $actor->id])],
        );
        $results = $this->runConcurrently($jobs);

        $this->assertOverlapped($results);
        $this->assertSame('suspended', Organization::query()->findOrFail($b->id)->status);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('acting_organization_id', $b->id)->count());
    }

    public function test_the_last_two_super_admins_cannot_both_be_revoked(): void
    {
        $one = $this->staff([], 'super_admin');
        $two = $this->staff([], 'super_admin');
        $ids = OrganizationMembership::query()->whereIn('user_id', [$one->id, $two->id])->pluck('id')->all();

        $results = $this->runConcurrently(array_map(fn ($id) => $this->service('revoke_membership', ['membership_id' => $id]), $ids));

        $this->assertOverlapped($results);
        $this->assertSame(['200:-', '409:last_super_admin'], $this->codes($results));
        $this->assertSame(1, OrganizationMembership::query()->where('status', 'active')->whereIn('user_id', [$one->id, $two->id])->count());
    }

    public function test_suspending_a_user_racing_their_login_leaves_no_usable_token(): void
    {
        $actor = $this->staff([], 'super_admin');
        $user = $this->customer();
        $code = $this->requestCode($user->phone);

        $jobs = array_merge(
            [$this->service('suspend_user', ['user_id' => $user->id, 'actor_id' => $actor->id])],
            array_fill(0, 4, $this->http('POST', '/api/v1/auth/otp/verify', ['phone' => $user->phone, 'code' => $code, 'audience' => 'customer_app', 'device_name' => 'racer'])),
        );
        $results = $this->runConcurrently($jobs);

        $this->assertOverlapped($results);
        $this->assertSame('suspended', User::query()->findOrFail($user->id)->status);
        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $user->id)->count(), 'no token may outlive the suspension');
    }

    public function test_concurrent_suspensions_of_the_last_super_admin_are_refused(): void
    {
        $actorOne = $this->staff([], 'admin');
        $actorTwo = $this->staff([], 'admin');
        $only = $this->staff([], 'super_admin');

        $results = $this->runConcurrently([
            $this->service('suspend_user', ['user_id' => $only->id, 'actor_id' => $actorOne->id]),
            $this->service('suspend_user', ['user_id' => $only->id, 'actor_id' => $actorTwo->id]),
        ]);

        $this->assertOverlapped($results);
        $this->assertSame('active', User::query()->findOrFail($only->id)->status);
        $this->assertSame(0, count(array_filter($results, fn ($r) => $r['status'] === 200)));
    }

    public function test_two_owners_suspending_each_other_concurrently_leave_one_active_owner(): void
    {
        $org = $this->organization();
        $one = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $two = $this->grant(User::factory()->create(), 'transport_owner', $org);

        $results = $this->runConcurrently([
            $this->service('suspend_user', ['user_id' => $two->id, 'actor_id' => $one->id]),
            $this->service('suspend_user', ['user_id' => $one->id, 'actor_id' => $two->id]),
        ]);

        $this->assertOverlapped($results);
        $this->assertSame(['200:-', '409:last_organization_owner'], $this->codes($results));
        $this->assertSame(1, User::query()->whereIn('id', [$one->id, $two->id])->where('status', 'active')->count());
    }
}
