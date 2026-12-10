<?php

declare(strict_types=1);

namespace Tests\Feature\Rls;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Organizations\Services\MembershipDirectory;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\InteractsWithRuntimeRole;

/**
 * The real login, context and administration flows, end to end, while the connection is the restricted runtime role
 * (RLS really enforced). These are the regression net for D3-07: no path may depend on seeing rows it is not entitled to.
 */
final class RlsRuntimeFlowsTest extends AuthzTestCase
{
    use InteractsWithRuntimeRole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requirePostgres();
    }

    private function staffToken(string $role = 'admin'): string
    {
        $this->bindFakeVerifier();
        $staff = $this->staff([], $role);
        $this->useRuntimeRole();
        [$id, $proof] = $this->startStaffLogin($staff);

        return (string) $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])->assertOk()->json('data.token');
    }

    public function test_the_directory_finds_a_users_memberships_only_through_the_subject_exception(): void
    {
        $org = $this->organization();
        $user = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $this->useRuntimeRole();

        $this->assertSame(0, DB::table('organization_memberships')->count(), 'no context: the table is invisible');
        $this->assertCount(1, app(MembershipDirectory::class)->eligible($user, Audience::TransportPortal));
        $this->assertSame(0, DB::table('organization_memberships')->count(), 'the exception did not outlive the call');
    }

    public function test_customer_organisation_and_staff_logins_work_under_the_runtime_role(): void
    {
        $customer = $this->customer();
        $org = $this->organization();
        $owner = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $this->bindFakeVerifier();
        $staff = $this->staff();
        $this->useRuntimeRole();

        $this->assertNotEmpty($this->loginCustomer($customer));
        $orgToken = $this->loginAs($owner, 'transport_portal');
        $this->assertSame($org->id, PersonalAccessToken::query()->whereHasMorph('tokenable', [User::class], fn ($q) => $q->whereKey($owner->id))->value('acting_organization_id'));
        $this->getAs($orgToken, '/api/v1/auth/context')->assertOk()->assertJsonPath('data.acting_organization.id', $org->id);

        [$id, $proof] = $this->startStaffLogin($staff);
        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])->assertOk();
    }

    public function test_a_user_without_memberships_is_still_refused_generically(): void
    {
        $plain = User::factory()->create();
        $this->useRuntimeRole();

        $this->postJson('/api/v1/auth/otp/request', ['phone' => $plain->phone, 'audience' => 'customer_app'])->assertOk();
        $this->assertSame(0, DB::table('otp_challenges')->count());
    }

    public function test_context_switching_and_the_acting_organisation_work_under_the_runtime_role(): void
    {
        $a = $this->organization('transport_company', 'active', 'A');
        $b = $this->organization('transport_company', 'active', 'B');
        $user = $this->grant($this->grant(User::factory()->create(), 'transport_owner', $a), 'transport_dispatcher', $b);
        $this->useRuntimeRole();

        $token = $this->loginAs($user, 'transport_portal');
        $this->getAs($token, '/api/v1/auth/context')->assertOk()->assertJsonCount(2, 'data.available_organizations');

        $this->sendAs($token, 'PUT', '/api/v1/auth/acting-organization', ['organization_id' => $b->id])->assertOk();
        $this->getAs($token, '/api/_p/items')->assertOk(); // a dispatcher may read...
        $this->sendAs($token, 'POST', '/api/_p/items', ['name' => 'x'])->assertStatus(403)->assertJsonPath('code', 'permission_denied'); // ...but not write
        $this->sendAs($token, 'PUT', '/api/v1/auth/acting-organization', ['organization_id' => $a->id])->assertOk();
        $this->sendAs($token, 'POST', '/api/_p/items', ['name' => 'x'])->assertOk(); // the owner may write
    }

    public function test_staff_administration_works_under_the_runtime_role_and_revocation_removes_tokens(): void
    {
        $org = $this->organization();
        $this->grant(User::factory()->create(), 'transport_owner', $org); // keeps the organisation's last-owner guard satisfied
        $member = $this->grant(User::factory()->create(), 'transport_dispatcher', $org);
        $memberToken = $this->asOwnerLogin($member);
        $adminToken = $this->staffToken();

        $this->sendAs($adminToken, 'GET', "/api/v1/admin/organizations/{$org->id}/memberships")->assertOk()->assertJsonCount(2, 'data');

        $membershipId = DB::table('organization_memberships')->where('user_id', $member->id)->value('id');
        $this->sendAs($adminToken, 'DELETE', "/api/v1/admin/memberships/{$membershipId}")->assertOk();

        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $member->id)->count(), 'token reconciliation saw the target user rows');
        $this->getAs($memberToken, '/api/_p/items')->assertStatus(401);
    }

    public function test_granting_a_membership_through_the_admin_api_works_under_the_runtime_role(): void
    {
        $org = $this->organization();
        $user = User::factory()->create();
        $adminToken = $this->staffToken();

        $this->sendAs($adminToken, 'POST', "/api/v1/admin/organizations/{$org->id}/memberships", ['user_id' => $user->id, 'role_key' => 'transport_dispatcher'])->assertStatus(201);

        $this->assertSame(1, (int) $this->asOwner(fn () => DB::table('organization_memberships')->where('user_id', $user->id)->count()));
    }

    /** Logs a member in as the owner role (setup), leaving the runtime role afterwards untouched. */
    private function asOwnerLogin(User $user): string
    {
        return $this->loginAs($user, 'transport_portal');
    }
}
