<?php

declare(strict_types=1);

namespace Tests\Feature\Authz;

use App\Models\User;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Models\OrganizationMembership;
use Laravel\Sanctum\PersonalAccessToken;

final class AdminApiTest extends AuthzTestCase
{
    /** Full staff login with a VERIFIED second factor (fake verifier). */
    private function adminToken(string $role = 'super_admin'): string
    {
        $this->bindFakeVerifier();
        $staff = $this->staff([], $role);
        [$id, $proof] = $this->startStaffLogin($staff);

        return (string) $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])
            ->assertOk()->json('data.token');
    }

    public function test_unauthenticated_and_wrong_audience_tokens_are_refused(): void
    {
        $this->getJson('/api/v1/admin/organizations')->assertStatus(401);

        $customer = $this->loginCustomer($this->customer());
        $this->getAs($customer, '/api/v1/admin/organizations')->assertStatus(403)->assertJsonPath('code', 'audience_mismatch');

        $org = $this->organization();
        $portal = $this->loginAs($this->grant(User::factory()->create(), 'transport_owner', $org), 'transport_portal');
        $this->getAs($portal, '/api/v1/admin/users')->assertStatus(403)->assertJsonPath('code', 'audience_mismatch');
    }

    /** @return array<string, array{string}> */
    public static function staffRoles(): array
    {
        return array_combine(
            ['super_admin', 'admin', 'operations', 'finance', 'support', 'warehouse_manager'],
            array_map(fn ($r) => [$r], ['super_admin', 'admin', 'operations', 'finance', 'support', 'warehouse_manager']),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('staffRoles')]
    public function test_every_route_follows_the_permission_catalogue_for_every_staff_role(string $role): void
    {
        $token = $this->adminToken($role);
        $org = $this->organization();
        $granted = (array) (config('portak_authorization.role_permissions')[$role] ?? []);

        $cases = [
            ['GET', '/api/v1/admin/organizations', [], 'organizations.organization.read'],
            ['GET', "/api/v1/admin/organizations/{$org->id}", [], 'organizations.organization.read'],
            ['GET', "/api/v1/admin/organizations/{$org->id}/memberships", [], 'organizations.membership.read'],
            ['GET', '/api/v1/admin/users', [], 'users.user.read'],
            ['GET', '/api/v1/admin/roles', [], 'roles.role.read'],
            ['GET', '/api/v1/admin/permissions', [], 'roles.permission.read'],
            ['POST', '/api/v1/admin/organizations', ['type' => 'china_partner', 'name' => 'N'], 'organizations.organization.create'],
            ['PATCH', "/api/v1/admin/organizations/{$org->id}", ['name' => 'Renamed'], 'organizations.organization.update'],
            ['POST', '/api/v1/admin/users', ['phone' => '+249977777771', 'name' => 'U'], 'users.user.create'],
        ];

        foreach ($cases as [$method, $uri, $body, $permission]) {
            $response = $this->sendAs($token, $method, $uri, $body);
            if (in_array($permission, $granted, true)) {
                $this->assertContains($response->status(), [200, 201], "$role should pass $method $uri");
            } else {
                $response->assertStatus(403)->assertJsonPath('code', 'permission_denied');
            }
        }
    }

    public function test_mutations_refuse_a_bypassed_second_factor_even_for_super_admin_but_reads_work(): void
    {
        config(['portak_auth.second_factor.staff_mode' => 'disabled']);
        $staff = $this->staff([], 'super_admin');
        $code = $this->requestCode($staff->phone, 'staff_dashboard');
        $token = (string) $this->verifyCode($staff->phone, $code, 'staff_dashboard')->assertOk()
            ->assertJsonPath('data.abilities.1', 'second_factor:bypassed')->json('data.token');

        $this->getAs($token, '/api/v1/admin/organizations')->assertOk();
        $this->sendAs($token, 'POST', '/api/v1/admin/organizations', ['type' => 'china_partner', 'name' => 'N'])
            ->assertStatus(403)->assertJsonPath('code', 'second_factor_required');
        $this->sendAs($token, 'POST', '/api/v1/admin/users', ['phone' => '+249977777772', 'name' => 'N'])
            ->assertStatus(403)->assertJsonPath('code', 'second_factor_required');
        $this->assertSame(0, Organization::query()->count());
    }

    public function test_organisation_lifecycle(): void
    {
        $token = $this->adminToken('admin');

        $id = (int) $this->sendAs($token, 'POST', '/api/v1/admin/organizations', ['type' => 'transport_company', 'name' => 'Nile Trucks', 'country_code' => 'sd'])
            ->assertStatus(201)->assertJsonPath('data.status', 'pending')->assertJsonPath('data.country_code', 'SD')->json('data.id');

        $this->sendAs($token, 'PATCH', "/api/v1/admin/organizations/$id", ['type' => 'china_partner'])->assertStatus(422);
        $this->sendAs($token, 'PATCH', "/api/v1/admin/organizations/$id", ['name' => 'Nile Trucks Co'])->assertOk()->assertJsonPath('data.name', 'Nile Trucks Co');
        $this->sendAs($token, 'POST', "/api/v1/admin/organizations/$id/suspend")->assertStatus(409)->assertJsonPath('code', 'invalid_status_transition');
        $this->sendAs($token, 'POST', "/api/v1/admin/organizations/$id/activate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->sendAs($token, 'POST', "/api/v1/admin/organizations/$id/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->sendAs($token, 'POST', "/api/v1/admin/organizations/$id/close")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->sendAs($token, 'POST', "/api/v1/admin/organizations/$id/activate")->assertStatus(409);
        $this->getAs($token, '/api/v1/admin/organizations?status=closed&type=transport_company')->assertOk()->assertJsonCount(1, 'data');
        $this->sendAs($token, 'POST', '/api/v1/admin/organizations', ['type' => 'storage_partner', 'name' => 'x'])->assertStatus(422);
    }

    public function test_suspending_an_organisation_stops_its_members_tokens(): void
    {
        $token = $this->adminToken('admin');
        $org = $this->organization();
        $member = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $memberToken = $this->loginAs($member, 'transport_portal');
        $this->getAs($memberToken, '/api/_p/customer')->assertStatus(403); // wrong audience probe route: sanity

        $this->sendAs($token, 'POST', "/api/v1/admin/organizations/{$org->id}/suspend")->assertOk();

        $this->getAs($memberToken, '/api/v1/auth/context')->assertStatus(401);
        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $member->id)->count());
    }

    public function test_staff_can_create_a_user_with_an_optional_email_which_must_be_valid_and_unique(): void
    {
        $token = $this->adminToken('admin');

        $this->sendAs($token, 'POST', '/api/v1/admin/users', ['phone' => '+249955555561', 'name' => 'E', 'email' => 'New.User@Example.com'])
            ->assertStatus(201)->assertJsonPath('data.email', 'new.user@example.com')->assertJsonPath('data.email_verified', false);
        $this->sendAs($token, 'POST', '/api/v1/admin/users', ['phone' => '+249955555562', 'name' => 'E', 'email' => 'NEW.user@example.com'])
            ->assertStatus(409)->assertJsonPath('code', 'user_exists');
        $this->sendAs($token, 'POST', '/api/v1/admin/users', ['phone' => '+249955555563', 'name' => 'E', 'email' => 'nope'])->assertStatus(422);
        $this->sendAs($token, 'POST', '/api/v1/admin/users', ['phone' => '+249955555564', 'name' => 'No Email'])->assertStatus(201)->assertJsonPath('data.email', null);
    }

    public function test_staff_created_users_cannot_log_in_until_given_a_membership(): void
    {
        $token = $this->adminToken('admin');

        $this->sendAs($token, 'POST', '/api/v1/admin/users', ['phone' => '+249955555551', 'name' => 'New Customer', 'locale' => 'ar'])
            ->assertStatus(201)->assertJsonPath('data.phone_verified', false)->assertJsonPath('data.status', 'active');
        $userId = User::query()->where('phone', '+249955555551')->value('id');

        $this->sendAs($token, 'POST', '/api/v1/admin/users', ['phone' => '+249955555551', 'name' => 'Dup'])->assertStatus(409)->assertJsonPath('code', 'user_exists');
        $this->sendAs($token, 'POST', '/api/v1/admin/users', ['phone' => '0911', 'name' => 'Bad'])->assertStatus(422);
        $this->sendAs($token, 'POST', '/api/v1/admin/users', ['phone' => '+249955555552', 'name' => 'X', 'locale' => 'fr'])->assertStatus(422);

        $this->postJson('/api/v1/auth/otp/request', ['phone' => '+249955555551', 'audience' => 'customer_app'])->assertOk();
        $this->assertNull($this->sender->lastCode('+249955555551'), 'no membership: no code');

        $this->sendAs($token, 'POST', '/api/v1/admin/memberships', ['user_id' => $userId, 'role_key' => 'customer'])->assertStatus(201);

        $code = $this->requestCode('+249955555551');
        $this->verifyCode('+249955555551', $code)->assertOk();
        $this->assertNotNull(User::query()->find($userId)->phone_verified_at);
    }

    public function test_membership_grant_and_revoke_rules(): void
    {
        $admin = $this->adminToken('admin');
        $org = $this->organization('transport_company');
        $partner = $this->organization('china_partner');
        $user = User::factory()->create();

        $this->sendAs($admin, 'POST', "/api/v1/admin/organizations/{$org->id}/memberships", ['user_id' => $user->id, 'role_key' => 'transport_owner'])->assertStatus(201);
        $this->sendAs($admin, 'POST', "/api/v1/admin/organizations/{$org->id}/memberships", ['user_id' => $user->id, 'role_key' => 'transport_owner'])->assertStatus(409)->assertJsonPath('code', 'membership_exists');
        $this->sendAs($admin, 'POST', "/api/v1/admin/organizations/{$partner->id}/memberships", ['user_id' => $user->id, 'role_key' => 'transport_owner'])->assertStatus(422)->assertJsonPath('code', 'role_organization_mismatch');
        $this->sendAs($admin, 'POST', '/api/v1/admin/memberships', ['user_id' => $user->id, 'role_key' => 'finance'])->assertStatus(403)->assertJsonPath('code', 'permission_denied');
        $this->sendAs($admin, 'POST', '/api/v1/admin/memberships', ['user_id' => $user->id, 'role_key' => 'nope'])->assertStatus(404);
        $this->sendAs($admin, 'POST', '/api/v1/admin/memberships', ['user_id' => 999999, 'role_key' => 'customer'])->assertStatus(422);

        $membershipId = OrganizationMembership::query()->where('user_id', $user->id)->value('id');

        // The organisation's only owner is protected (D3-08); a second owner lifts the guard.
        $this->sendAs($admin, 'POST', "/api/v1/admin/memberships/$membershipId/suspend")->assertStatus(409)->assertJsonPath('code', 'last_organization_owner');
        $this->sendAs($admin, 'DELETE', "/api/v1/admin/memberships/$membershipId")->assertStatus(409)->assertJsonPath('code', 'last_organization_owner');
        $second = User::factory()->create();
        $this->sendAs($admin, 'POST', "/api/v1/admin/organizations/{$org->id}/memberships", ['user_id' => $second->id, 'role_key' => 'transport_owner'])->assertStatus(201);

        $this->sendAs($admin, 'POST', "/api/v1/admin/memberships/$membershipId/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->sendAs($admin, 'POST', "/api/v1/admin/memberships/$membershipId/reactivate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->sendAs($admin, 'DELETE', "/api/v1/admin/memberships/$membershipId", ['reason' => 'left'])->assertOk()->assertJsonPath('data.status', 'revoked');
        $this->sendAs($admin, 'DELETE', "/api/v1/admin/memberships/$membershipId")->assertStatus(409)->assertJsonPath('code', 'already_revoked');
        $this->getAs($admin, "/api/v1/admin/organizations/{$org->id}/memberships")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_only_a_super_admin_can_grant_platform_roles_and_never_to_oneself(): void
    {
        $superToken = $this->adminToken('super_admin');
        $target = User::factory()->create();

        $this->sendAs($superToken, 'POST', '/api/v1/admin/memberships', ['user_id' => $target->id, 'role_key' => 'finance'])->assertStatus(201);
        $self = PersonalAccessToken::query()->latest('id')->first()->tokenable_id;
        $this->sendAs($superToken, 'POST', '/api/v1/admin/memberships', ['user_id' => $self, 'role_key' => 'finance'])->assertStatus(403)->assertJsonPath('code', 'self_membership_change');

        $ownMembership = OrganizationMembership::query()->where('user_id', $self)->firstOrFail();
        $this->sendAs($superToken, 'DELETE', "/api/v1/admin/memberships/{$ownMembership->id}")->assertStatus(403)->assertJsonPath('code', 'self_membership_change');
    }

    public function test_users_can_be_suspended_and_reactivated_and_tokens_die_with_the_suspension(): void
    {
        $admin = $this->adminToken('admin');
        $customer = $this->customer();
        $customerToken = $this->loginCustomer($customer);

        $this->sendAs($admin, 'POST', "/api/v1/admin/users/{$customer->id}/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->getAs($customerToken, '/api/v1/auth/me')->assertStatus(401);
        $this->sendAs($admin, 'POST', "/api/v1/admin/users/{$customer->id}/suspend")->assertStatus(409);

        $this->sendAs($admin, 'POST', "/api/v1/admin/users/{$customer->id}/reactivate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->loginCustomer($customer->fresh());
    }

    public function test_staff_cannot_suspend_themselves_or_the_last_super_admin(): void
    {
        $this->bindFakeVerifier();
        $onlySuper = $this->staff([], 'super_admin');
        [$id, $proof] = $this->startStaffLogin($onlySuper);
        $superToken = (string) $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])->json('data.token');

        $this->sendAs($superToken, 'POST', "/api/v1/admin/users/{$onlySuper->id}/suspend")->assertStatus(403)->assertJsonPath('code', 'self_membership_change');

        // An admin can suspend users but the last super_admin is protected.
        $adminToken = $this->adminToken('admin');
        $this->sendAs($adminToken, 'POST', "/api/v1/admin/users/{$onlySuper->id}/suspend")->assertStatus(409)->assertJsonPath('code', 'last_super_admin');
        $this->assertSame('active', $onlySuper->fresh()->status);
    }

    public function test_roles_and_permissions_are_read_only_and_expose_no_secrets(): void
    {
        $token = $this->adminToken('admin');

        $roles = $this->getAs($token, '/api/v1/admin/roles')->assertOk();
        $this->assertContains('super_admin', array_column($roles->json('data'), 'key'));
        $this->getAs($token, '/api/v1/admin/permissions')->assertOk();
        $this->sendAs($token, 'POST', '/api/v1/admin/roles', ['key' => 'x'])->assertStatus(405);
        $this->sendAs($token, 'DELETE', '/api/v1/admin/roles/1')->assertStatus(404);
    }

    public function test_user_listings_never_contain_credentials(): void
    {
        $token = $this->adminToken('admin');
        $this->customer();

        $body = (string) $this->getAs($token, '/api/v1/admin/users')->assertOk()->getContent();
        foreach (['password', 'remember_token', 'code_hash', 'verifier_state'] as $needle) {
            $this->assertStringNotContainsString($needle, $body);
        }
    }
}
