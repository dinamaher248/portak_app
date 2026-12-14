<?php

declare(strict_types=1);

namespace Tests\Feature\Rls;

use App\Support\Database\RlsSession;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\InteractsWithRuntimeRole;

/** The request transaction and the database settings come from the LIVE context only (PostgreSQL). */
final class RlsSessionTest extends AuthzTestCase
{
    use InteractsWithRuntimeRole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requirePostgres();
    }

    private function settings(string $token, string $name, array $headers = [], string $query = ''): array
    {
        $this->app['auth']->forgetGuards();

        return (array) $this->withToken($token)->withHeaders($headers)->getJson('/api/_p/rls-settings-'.$name.$query)->assertOk()->json('settings');
    }

    public function test_a_platform_staff_token_gets_platform_access_and_its_own_user_id_only(): void
    {
        $staff = $this->staff();
        $token = $this->loginAs($staff, 'staff_dashboard');

        $s = $this->settings($token, 'staff');

        $this->assertSame((string) $staff->id, $s['current_user_id']);
        $this->assertSame('', $s['current_org']);
        $this->assertSame('staff_dashboard', $s['audience']);
        $this->assertSame('on', $s['platform_access']);
        $this->assertSame('', $s['subject_user']);
    }

    public function test_an_organisation_token_gets_its_organisation_and_never_platform_access(): void
    {
        $org = $this->organization();
        $user = $this->grant(\App\Models\User::factory()->create(), 'transport_owner', $org);
        $token = $this->loginAs($user, 'transport_portal');

        $s = $this->settings($token, 'transport');

        $this->assertSame((string) $org->id, $s['current_org']);
        $this->assertSame('transport_portal', $s['audience']);
        $this->assertSame('off', $s['platform_access']);
    }

    public function test_a_customer_token_has_no_organisation_and_no_platform_access(): void
    {
        $customer = $this->customer();
        $token = $this->loginAs($customer, 'customer_app');

        $s = $this->settings($token, 'customer');

        $this->assertSame((string) $customer->id, $s['current_user_id']);
        $this->assertSame('', $s['current_org']);
        $this->assertSame('off', $s['platform_access']);
    }

    public function test_a_user_with_platform_and_organisation_memberships_gets_platform_access_only_on_the_staff_audience(): void
    {
        $org = $this->organization();
        $user = $this->staff();
        $this->grant($user, 'transport_owner', $org);

        $this->assertSame('on', $this->settings($this->loginAs($user, 'staff_dashboard'), 'staff')['platform_access']);
        $this->assertSame('off', $this->settings($this->loginAs($user, 'transport_portal'), 'transport')['platform_access']);
    }

    public function test_forged_headers_query_and_body_cannot_change_any_setting(): void
    {
        $org = $this->organization();
        $other = $this->organization('transport_company', 'active', 'Other');
        $user = $this->grant(\App\Models\User::factory()->create(), 'transport_owner', $org);
        $token = $this->loginAs($user, 'transport_portal');

        $s = $this->settings($token, 'transport', [
            'X-Organization-Id' => (string) $other->id, 'X-Platform-Access' => 'on', 'X-Current-User' => '1',
        ], '?organization_id='.$other->id.'&acting_organization_id='.$other->id.'&platform_access=on&current_user=1&app.platform_access=on');

        $this->assertSame((string) $org->id, $s['current_org']);
        $this->assertSame((string) $user->id, $s['current_user_id']);
        $this->assertSame('off', $s['platform_access']);
    }

    public function test_every_request_overwrites_all_settings_so_a_previous_requests_context_never_carries_over(): void
    {
        $org = $this->organization();
        $owner = $this->grant(\App\Models\User::factory()->create(), 'transport_owner', $org);
        $staff = $this->staff();
        $ownerToken = $this->loginAs($owner, 'transport_portal');
        $staffToken = $this->loginAs($staff, 'staff_dashboard');
        $customerToken = $this->loginAs($this->customer(), 'customer_app');

        $this->settings($staffToken, 'staff');                       // platform_access = on
        $afterStaff = $this->settings($customerToken, 'customer');   // must NOT inherit it
        $this->assertSame('off', $afterStaff['platform_access']);
        $this->assertSame('', $afterStaff['current_org']);

        $this->settings($ownerToken, 'transport');                   // org set
        $afterOrg = $this->settings($customerToken, 'customer');
        $this->assertSame('', $afterOrg['current_org']);
        $this->assertSame('customer_app', $afterOrg['audience']);
    }

    public function test_the_request_runs_inside_exactly_one_extra_transaction_level(): void
    {
        $token = $this->loginAs($this->staff(), 'staff_dashboard');
        $before = DB::transactionLevel();

        $this->app['auth']->forgetGuards();
        $level = $this->withToken($token)->getJson('/api/_p/rls-settings-staff')->assertOk()->json('level');

        $this->assertSame($before + 1, $level);
        $this->assertSame($before, DB::transactionLevel(), 'the request transaction is closed again');
        $this->assertFalse(app(RlsSession::class)->isOpen());
    }

    public function test_a_refused_request_still_closes_its_transaction_and_commits_a_deliberate_cleanup(): void
    {
        $org = $this->organization();
        $foreign = $this->organization('transport_company', 'active', 'Foreign');
        $user = $this->grant(\App\Models\User::factory()->create(), 'transport_owner', $org);
        $token = $this->loginAs($user, 'transport_portal');
        $before = DB::transactionLevel();

        DB::table('personal_access_tokens')->update(['acting_organization_id' => $foreign->id]); // not a member there
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/_p/rls-settings-transport')->assertStatus(403);

        $this->assertSame($before, DB::transactionLevel());
        $this->assertNull(DB::table('personal_access_tokens')->value('acting_organization_id'), 'the invalid selection is cleared even though the request was refused');
    }

    public function test_an_unexpected_error_rolls_the_request_back(): void
    {
        $user = $this->customer();
        $token = $this->loginAs($user, 'customer_app');
        \Illuminate\Support\Facades\Route::middleware(['api', 'auth:sanctum', 'token.audience:customer_app', 'account.active', 'rls.session', 'acting.organization'])
            ->get('/api/_p/boom', function () {
                DB::table('users')->where('id', auth()->id())->update(['name' => 'changed-by-failed-request']);

                throw new \RuntimeException('unexpected');
            });

        $before = DB::transactionLevel();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/_p/boom')->assertStatus(500);

        $this->assertSame($before, DB::transactionLevel());
        $this->assertNotSame('changed-by-failed-request', DB::table('users')->where('id', $user->id)->value('name'));
    }

    public function test_the_session_is_a_noop_outside_a_request_and_discard_is_safe(): void
    {
        $session = app(RlsSession::class);
        $before = DB::transactionLevel();

        $session->close(true);
        $session->discard();

        $this->assertSame($before, DB::transactionLevel());
        $this->assertFalse($session->isOpen());
    }

    public function test_subject_user_is_set_only_for_the_callback_and_restored(): void
    {
        $session = app(RlsSession::class);
        DB::beginTransaction();
        $session->open((int) $this->staff()->id);

        $inside = $session->withSubject(999, fn () => DB::selectOne("select current_setting('app.subject_user', true) as s")->s);
        $after = DB::selectOne("select current_setting('app.subject_user', true) as s")->s;
        $sameUser = $session->withSubject($session->actorId(), fn () => DB::selectOne("select current_setting('app.subject_user', true) as s")->s);

        $session->close(true);
        DB::rollBack();

        $this->assertSame('999', $inside);
        $this->assertSame('', $after);
        $this->assertSame('', $sameUser, 'the authenticated user never needs the subject exception');
    }
}
