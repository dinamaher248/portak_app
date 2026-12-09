<?php

declare(strict_types=1);

namespace Tests\Feature\Authz;

use App\Models\User;
use App\Modules\Organizations\Models\OrganizationMembership;
use App\Modules\Organizations\Services\MembershipService;
use App\Modules\Auth\Services\TokenContextReconciler;
use Laravel\Sanctum\PersonalAccessToken;

final class RevocationTest extends AuthzTestCase
{
    public function test_a_revoked_membership_is_refused_on_the_next_request_and_its_token_is_removed(): void
    {
        $org = $this->organization();
        $user = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $token = $this->loginAs($user, 'transport_portal');
        $this->getAs($token, '/api/_p/items')->assertOk();

        $membership = OrganizationMembership::query()->where('user_id', $user->id)->firstOrFail();
        app(MembershipService::class)->revoke($membership, null, 'left company');

        $this->getAs($token, '/api/_p/items')->assertStatus(401); // token deleted by reconciliation
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_the_live_check_alone_refuses_even_if_reconciliation_never_ran(): void
    {
        $org = $this->organization();
        $user = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $token = $this->loginAs($user, 'transport_portal');

        // Revoke without any token tidy-up.
        OrganizationMembership::query()->where('user_id', $user->id)->update(['status' => 'revoked', 'revoked_at' => now()]);

        $this->getAs($token, '/api/_p/items')->assertStatus(403)->assertJsonPath('code', 'audience_not_eligible');
    }

    public function test_a_suspended_then_reactivated_membership_works_again(): void
    {
        $org = $this->organization();
        $other = $this->organization('transport_company', 'active', 'Second');
        $user = $this->grant($this->grant(User::factory()->create(), 'transport_owner', $org), 'transport_owner', $other);
        $token = $this->loginAs($user, 'transport_portal');
        $this->sendAs($token, 'PUT', '/api/v1/auth/acting-organization', ['organization_id' => $org->id])->assertOk();

        $membership = OrganizationMembership::query()->where('user_id', $user->id)->where('organization_id', $org->id)->firstOrFail();
        app(MembershipService::class)->suspend($membership, null);

        // Still has a live membership in the other organisation: token survives but the selection is cleared.
        $this->getAs($token, '/api/_p/items')->assertStatus(403)->assertJsonPath('code', 'acting_organization_required');

        app(MembershipService::class)->reactivate($membership->fresh(), null);
        $this->sendAs($token, 'PUT', '/api/v1/auth/acting-organization', ['organization_id' => $org->id])->assertOk();
        $this->getAs($token, '/api/_p/items')->assertOk();
    }

    public function test_a_suspended_organisation_stops_working_immediately(): void
    {
        $org = $this->organization();
        $user = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $token = $this->loginAs($user, 'transport_portal');

        $org->forceFill(['status' => 'suspended'])->save();
        $this->getAs($token, '/api/_p/items')->assertStatus(403);

        app(TokenContextReconciler::class)->reconcileOrganization($org->id);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_other_devices_with_still_valid_authority_are_unaffected(): void
    {
        $user = $this->customer();
        $org = $this->organization();
        $this->grant($user, 'transport_owner', $org);
        $customerToken = $this->loginCustomer($user);
        $portalToken = $this->loginAs($user, 'transport_portal');

        $membership = OrganizationMembership::query()->where('user_id', $user->id)->where('organization_id', $org->id)->firstOrFail();
        app(MembershipService::class)->revoke($membership, null);

        $this->getAs($customerToken, '/api/_p/customer')->assertOk();
        $this->getAs($portalToken, '/api/_p/items')->assertStatus(401);
    }

    public function test_login_is_refused_without_a_live_membership_and_the_response_stays_generic(): void
    {
        $org = $this->organization();
        $user = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $membership = OrganizationMembership::query()->where('user_id', $user->id)->firstOrFail();
        app(MembershipService::class)->revoke($membership, null);

        $before = $this->postJson('/api/v1/auth/otp/request', ['phone' => '+249911111111', 'audience' => 'transport_portal'])->assertOk()->json();
        $after = $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone, 'audience' => 'transport_portal'])->assertOk()->json();

        $this->assertSame($before, $after);
        $this->assertNull($this->sender->lastCode($user->phone));
    }

    public function test_a_membership_revoked_between_otp_and_second_factor_completion_gets_no_token(): void
    {
        $this->bindFakeVerifier();
        $staff = $this->staff();
        [$id, $proof] = $this->startStaffLogin($staff);

        $membership = OrganizationMembership::query()->where('user_id', $staff->id)->firstOrFail();
        app(MembershipService::class)->revoke($membership, null);

        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])->assertStatus(410);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_suspending_a_user_cannot_leave_a_usable_token(): void
    {
        $user = $this->customer();
        $token = $this->loginCustomer($user);

        $user->forceFill(['status' => 'suspended'])->save();
        app(TokenContextReconciler::class)->revokeAllTokens($user);

        $this->getAs($token, '/api/v1/auth/me')->assertStatus(401);
    }
}
