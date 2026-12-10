<?php

declare(strict_types=1);

namespace Tests\Feature\Authz;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Models\OrganizationMembership;
use App\Modules\Organizations\Services\MembershipService;
use App\Modules\Roles\Support\AuthzException;
use App\Modules\Users\Services\UserAdminService;

/** Step 03 / S5: organisation owners manage EXISTING members of their own organisation; the last owner is protected. */
final class OrgMemberManagementTest extends AuthzTestCase
{
    /** @return array{0: Organization, 1: User, 2: string} */
    private function orgWithOwner(string $name = 'A'): array
    {
        $org = $this->organization('transport_company', 'active', $name);
        $owner = $this->grant(User::factory()->create(), 'transport_owner', $org);

        return [$org, $owner, $this->loginAs($owner, 'transport_portal')];
    }

    private function membershipOf(User $user, Organization $org): OrganizationMembership
    {
        return OrganizationMembership::query()->where('user_id', $user->id)->where('organization_id', $org->id)->where('status', '!=', 'revoked')->firstOrFail();
    }

    private function code(callable $fn): string
    {
        try {
            $fn();
        } catch (AuthzException $e) {
            return $e->errorCode.':'.$e->status;
        }

        return 'no-exception';
    }

    public function test_list_shows_only_own_organisation_members_with_a_masked_phone(): void
    {
        [$a, $owner, $token] = $this->orgWithOwner('A');
        [$b] = $this->orgWithOwner('B');
        $dispatcher = $this->grant(User::factory()->create(), 'transport_dispatcher', $a);

        $res = $this->getAs($token, '/api/v1/org/members')->assertOk();
        $ids = collect($res->json('data'))->pluck('user_id')->all();

        $this->assertEqualsCanonicalizing([$owner->id, $dispatcher->id], $ids);
        $this->assertStringContainsString('*', (string) $res->json('data.0.phone'));
        $this->assertNotSame($owner->phone, $res->json('data.0.phone'));
        $this->assertSame(0, OrganizationMembership::query()->where('organization_id', $b->id)->whereIn('user_id', $ids)->count());
    }

    public function test_a_dispatcher_cannot_list_or_manage_members(): void
    {
        [$a] = $this->orgWithOwner();
        $dispatcher = $this->grant(User::factory()->create(), 'transport_dispatcher', $a);
        $token = $this->loginAs($dispatcher, 'transport_portal');

        $this->getAs($token, '/api/v1/org/members')->assertStatus(403);
        $target = $this->membershipOf($dispatcher, $a);
        $this->sendAs($token, 'POST', "/api/v1/org/members/{$target->id}/suspend")->assertStatus(403);
    }

    public function test_owner_suspends_reactivates_and_revokes_a_member(): void
    {
        [$a, , $token] = $this->orgWithOwner();
        $member = $this->grant(User::factory()->create(), 'transport_dispatcher', $a);
        $m = $this->membershipOf($member, $a);

        $this->sendAs($token, 'POST', "/api/v1/org/members/{$m->id}/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->sendAs($token, 'POST', "/api/v1/org/members/{$m->id}/reactivate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->sendAs($token, 'DELETE', "/api/v1/org/members/{$m->id}", ['reason' => 'left'])->assertOk()->assertJsonPath('data.status', 'revoked');
        $this->sendAs($token, 'POST', "/api/v1/org/members/{$m->id}/suspend")->assertStatus(409);
    }

    public function test_a_foreign_membership_is_404_and_unchanged(): void
    {
        [, , $tokenA] = $this->orgWithOwner('A');
        [$b] = $this->orgWithOwner('B');
        $victim = $this->grant(User::factory()->create(), 'transport_dispatcher', $b);
        $m = $this->membershipOf($victim, $b);

        $this->sendAs($tokenA, 'POST', "/api/v1/org/members/{$m->id}/suspend")->assertStatus(404)->assertJsonPath('code', 'membership_not_found');
        $this->sendAs($tokenA, 'DELETE', "/api/v1/org/members/{$m->id}")->assertStatus(404);
        $this->sendAs($tokenA, 'PUT', "/api/v1/org/members/{$m->id}/role", ['role_key' => 'transport_owner'])->assertStatus(404);
        $this->assertSame('active', $m->fresh()->status);
        $this->assertSame('transport_dispatcher', $m->fresh()->role->key);
    }

    public function test_an_owner_cannot_change_their_own_membership(): void
    {
        [$a, $owner, $token] = $this->orgWithOwner();
        $mine = $this->membershipOf($owner, $a);

        $this->sendAs($token, 'POST', "/api/v1/org/members/{$mine->id}/suspend")->assertStatus(403)->assertJsonPath('code', 'self_membership_change');
        $this->sendAs($token, 'PUT', "/api/v1/org/members/{$mine->id}/role", ['role_key' => 'transport_dispatcher'])->assertStatus(403);
        $this->assertSame('active', $mine->fresh()->status);
    }

    public function test_role_change_grants_the_new_role_and_revokes_the_old_one_atomically(): void
    {
        [$a, , $token] = $this->orgWithOwner();
        $member = $this->grant(User::factory()->create(), 'transport_dispatcher', $a);
        $old = $this->membershipOf($member, $a);

        $this->sendAs($token, 'PUT', "/api/v1/org/members/{$old->id}/role", ['role_key' => 'transport_owner'])
            ->assertOk()->assertJsonPath('data.role', 'transport_owner');

        $this->assertSame('revoked', $old->fresh()->status);
        $this->assertSame('role_changed', $old->fresh()->revoke_reason);
        $this->assertSame('transport_owner', $this->membershipOf($member, $a)->role->key);
    }

    public function test_role_change_rejects_platform_roles_and_other_organisation_types(): void
    {
        [$a, , $token] = $this->orgWithOwner();
        $member = $this->grant(User::factory()->create(), 'transport_dispatcher', $a);
        $old = $this->membershipOf($member, $a);

        foreach (['super_admin', 'admin', 'customer', 'china_partner_admin'] as $role) {
            $res = $this->sendAs($token, 'PUT', "/api/v1/org/members/{$old->id}/role", ['role_key' => $role]);
            $this->assertContains($res->status(), [403, 409, 422], "role $role must be refused");
        }
        $this->assertSame('active', $old->fresh()->status);
        $this->assertSame('transport_dispatcher', $this->membershipOf($member, $a)->role->key);
    }

    public function test_role_change_of_an_inactive_member_is_a_409(): void
    {
        [$a, , $token] = $this->orgWithOwner();
        $member = $this->grant(User::factory()->create(), 'transport_dispatcher', $a);
        $m = $this->membershipOf($member, $a);
        $this->sendAs($token, 'POST', "/api/v1/org/members/{$m->id}/suspend")->assertOk();

        $this->sendAs($token, 'PUT', "/api/v1/org/members/{$m->id}/role", ['role_key' => 'transport_owner'])
            ->assertStatus(409)->assertJsonPath('code', 'membership_not_active');
    }

    public function test_the_last_owner_cannot_be_revoked_or_suspended_by_staff_but_a_second_owner_frees_it(): void
    {
        [$a, $owner] = $this->orgWithOwner();
        $staff = $this->staff([], 'admin');
        $by = $this->contextFor($staff, Audience::StaffDashboard);
        $svc = app(MembershipService::class);
        $m = $this->membershipOf($owner, $a);

        $this->assertSame('last_organization_owner:409', $this->code(fn () => $svc->revoke($m, $by)));
        $this->assertSame('last_organization_owner:409', $this->code(fn () => $svc->suspend($m, $by)));
        $this->assertSame('active', $m->fresh()->status);

        $second = $this->grant(User::factory()->create(), 'transport_owner', $a);
        $svc->revoke($m, $by);
        $this->assertSame('revoked', $m->fresh()->status);

        // The survivor is now the last owner.
        $this->assertSame('last_organization_owner:409', $this->code(fn () => $svc->revoke($this->membershipOf($second, $a), $by)));
    }

    public function test_owners_of_different_organisations_do_not_count_for_each_other(): void
    {
        [$a, $ownerA] = $this->orgWithOwner('A');
        $this->orgWithOwner('B');
        $by = $this->contextFor($this->staff([], 'admin'), Audience::StaffDashboard);

        $this->assertSame('last_organization_owner:409', $this->code(fn () => app(MembershipService::class)->revoke($this->membershipOf($ownerA, $a), $by)));
    }

    public function test_suspending_the_user_who_is_the_last_owner_is_refused_and_allowed_with_a_second_owner(): void
    {
        [$a, $owner] = $this->orgWithOwner();
        $actor = $this->staff([], 'admin');
        $users = app(UserAdminService::class);

        try {
            $users->suspend($owner, $actor);
            $this->fail('expected last_organization_owner');
        } catch (AuthzException $e) {
            $this->assertSame('last_organization_owner', $e->errorCode);
        }
        $this->assertSame('active', $owner->fresh()->status);

        $this->grant(User::factory()->create(), 'transport_owner', $a);
        $users->suspend($owner, $actor);
        $this->assertSame('suspended', $owner->fresh()->status);
    }

    public function test_role_change_is_organisation_side_only_and_a_staff_context_is_refused_without_side_effects(): void
    {
        [$a, , $token] = $this->orgWithOwner();
        $second = $this->grant(User::factory()->create(), 'transport_owner', $a);
        $m = $this->membershipOf($second, $a);

        // Two owners: the first may demote the second (one owner remains).
        $this->sendAs($token, 'PUT', "/api/v1/org/members/{$m->id}/role", ['role_key' => 'transport_dispatcher'])->assertOk();

        $by = $this->contextFor($this->staff([], 'admin'), Audience::StaffDashboard);
        $before = OrganizationMembership::query()->where('organization_id', $a->id)->count();
        $this->assertSame('organization_context_required:403', $this->code(fn () => app(MembershipService::class)->changeRole($this->membershipOf($second, $a), 'transport_owner', $by)));
        $this->assertSame($before, OrganizationMembership::query()->where('organization_id', $a->id)->count());
    }

    public function test_demotion_takes_effect_on_the_members_live_permissions(): void
    {
        [$a, , $token] = $this->orgWithOwner();
        $second = $this->grant(User::factory()->create(), 'transport_owner', $a);
        $secondToken = $this->loginAs($second, 'transport_portal');
        $this->getAs($secondToken, '/api/v1/org/members')->assertOk();

        $m = $this->membershipOf($second, $a);
        $this->sendAs($token, 'PUT', "/api/v1/org/members/{$m->id}/role", ['role_key' => 'transport_dispatcher'])->assertOk();

        $this->getAs($secondToken, '/api/v1/org/members')->assertStatus(403);
    }
}
