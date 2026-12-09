<?php

declare(strict_types=1);

namespace Tests\Feature\Authz;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Organizations\Models\OrganizationMembership;
use App\Modules\Organizations\Services\MembershipService;
use App\Modules\Roles\Services\RoleCatalogSynchronizer;
use App\Modules\Roles\Support\AuthzException;

final class MembershipServiceTest extends AuthzTestCase
{
    private MembershipService $memberships;

    protected function setUp(): void
    {
        parent::setUp();
        $this->memberships = app(MembershipService::class);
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

    public function test_grant_creates_a_live_membership_with_the_roles_scope(): void
    {
        $org = $this->organization();
        $user = User::factory()->create();

        $m = $this->memberships->grant($user, 'transport_dispatcher', $org);

        $this->assertSame('active', $m->status);
        $this->assertSame('organization', $m->scope);
        $this->assertSame($org->id, $m->organization_id);
    }

    public function test_duplicate_live_membership_is_a_409_including_for_platform_scope(): void
    {
        $org = $this->organization();
        $user = User::factory()->create();
        $this->memberships->grant($user, 'transport_owner', $org);
        $this->memberships->grant($user, 'operations', null);

        $this->assertSame('membership_exists:409', $this->code(fn () => $this->memberships->grant($user, 'transport_owner', $org)));
        $this->assertSame('membership_exists:409', $this->code(fn () => $this->memberships->grant($user, 'operations', null)));
    }

    public function test_revoked_memberships_are_history_and_a_regrant_inserts_a_new_row(): void
    {
        $org = $this->organization();
        $user = User::factory()->create();
        $first = $this->memberships->grant($user, 'transport_owner', $org);
        $this->memberships->revoke($first, null, 'test');

        $second = $this->memberships->grant($user, 'transport_owner', $org);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, OrganizationMembership::query()->where('user_id', $user->id)->count());
        $this->assertSame('revoked', $first->fresh()->status);
        $this->assertNotNull($first->fresh()->revoked_at);
        $this->assertSame('already_revoked:409', $this->code(fn () => $this->memberships->revoke($first, null)));
        $this->assertSame('already_revoked:409', $this->code(fn () => $this->memberships->suspend($first, null)));
    }

    public function test_shape_rules(): void
    {
        $transport = $this->organization('transport_company');
        $partner = $this->organization('china_partner');
        $closed = $this->organization('transport_company', 'closed');
        $suspended = $this->organization('transport_company', 'suspended');
        $user = User::factory()->create();

        $this->assertSame('role_not_found:404', $this->code(fn () => $this->memberships->grant($user, 'nope', null)));
        $this->assertSame('role_organization_mismatch:422', $this->code(fn () => $this->memberships->grant($user, 'transport_owner', $partner)));
        $this->assertSame('role_organization_mismatch:422', $this->code(fn () => $this->memberships->grant($user, 'transport_owner', null)));
        $this->assertSame('role_organization_mismatch:422', $this->code(fn () => $this->memberships->grant($user, 'customer', $transport)));
        $this->assertSame('role_organization_mismatch:422', $this->code(fn () => $this->memberships->grant($user, 'operations', $transport)));
        $this->assertSame('organization_unavailable:409', $this->code(fn () => $this->memberships->grant($user, 'transport_owner', $closed)));
        $this->assertSame('organization_unavailable:409', $this->code(fn () => $this->memberships->grant($user, 'transport_owner', $suspended)));
    }

    public function test_only_a_super_admin_may_grant_or_revoke_platform_roles(): void
    {
        $superAdmin = $this->staff([], 'super_admin');
        $admin = $this->staff([], 'admin');
        $target = User::factory()->create();

        $adminCtx = $this->contextFor($admin, Audience::StaffDashboard);
        $superCtx = $this->contextFor($superAdmin, Audience::StaffDashboard);

        $this->assertSame('permission_denied:403', $this->code(fn () => $this->memberships->grant($target, 'finance', null, $adminCtx)));
        $membership = $this->memberships->grant($target, 'finance', null, $superCtx);

        $this->assertSame('permission_denied:403', $this->code(fn () => $this->memberships->revoke($membership, $adminCtx)));
        $this->memberships->revoke($membership, $superCtx);
        $this->assertSame('revoked', $membership->fresh()->status);
    }

    public function test_an_admin_may_grant_organisation_and_customer_roles(): void
    {
        $admin = $this->staff([], 'admin');
        $ctx = $this->contextFor($admin, Audience::StaffDashboard);
        $org = $this->organization();

        $this->memberships->grant(User::factory()->create(), 'transport_owner', $org, $ctx);
        $this->memberships->grant(User::factory()->create(), 'customer', null, $ctx);
        $this->assertSame(1, OrganizationMembership::query()->where('granted_by', $admin->id)->where('scope', 'customer')->count());
    }

    public function test_a_grantor_cannot_hand_out_permissions_they_do_not_hold(): void
    {
        // Support may grant memberships (test config) but does not hold probe.read, which transport_owner carries.
        config(['portak_authorization.role_permissions' => array_merge((array) config('portak_authorization.role_permissions'), [
            'support' => ['organizations.organization.read', 'users.user.read', 'organizations.membership.grant'],
        ])]);
        app(RoleCatalogSynchronizer::class)->sync();

        $support = $this->staff([], 'support');
        $ctx = $this->contextFor($support, Audience::StaffDashboard);

        $this->assertSame('permission_not_grantable:403', $this->code(
            fn () => $this->memberships->grant(User::factory()->create(), 'transport_owner', $this->organization(), $ctx)
        ));
        // A role whose permissions are all held is fine.
        $this->memberships->grant(User::factory()->create(), 'customer', null, $ctx);
        $this->assertTrue(true);
    }

    public function test_nobody_changes_their_own_memberships(): void
    {
        $superAdmin = $this->staff([], 'super_admin');
        $other = $this->staff([], 'super_admin');
        $ctx = $this->contextFor($superAdmin, Audience::StaffDashboard);
        $own = OrganizationMembership::query()->where('user_id', $superAdmin->id)->firstOrFail();

        $this->assertSame('self_membership_change:403', $this->code(fn () => $this->memberships->revoke($own, $ctx)));
        $this->assertSame('self_membership_change:403', $this->code(fn () => $this->memberships->grant($superAdmin, 'finance', null, $ctx)));
        $this->assertNotNull($other);
    }

    public function test_the_last_active_super_admin_is_protected(): void
    {
        $only = $this->staff([], 'super_admin');
        $membership = OrganizationMembership::query()->where('user_id', $only->id)->firstOrFail();

        $this->assertSame('last_super_admin:409', $this->code(fn () => $this->memberships->revoke($membership, null)));
        $this->assertSame('last_super_admin:409', $this->code(fn () => $this->memberships->suspend($membership, null)));

        $second = $this->staff([], 'super_admin');
        $this->memberships->revoke($membership, null); // allowed: another active super_admin remains
        $remaining = OrganizationMembership::query()->where('user_id', $second->id)->firstOrFail();
        $this->assertSame('last_super_admin:409', $this->code(fn () => $this->memberships->revoke($remaining, null)));
    }

    public function test_status_transitions(): void
    {
        $org = $this->organization();
        $m = $this->memberships->grant(User::factory()->create(), 'transport_owner', $org);

        $this->assertSame('invalid_status_transition:409', $this->code(fn () => $this->memberships->reactivate($m, null)));
        $this->memberships->suspend($m, null);
        $this->assertSame('invalid_status_transition:409', $this->code(fn () => $this->memberships->suspend($m->fresh(), null)));
        $this->memberships->reactivate($m->fresh(), null);
        $this->assertSame('active', $m->fresh()->status);
    }

    public function test_membership_changes_are_audited_without_secrets(): void
    {
        $recorder = new class implements \App\Support\Audit\AuditRecorder {
            /** @var list<array{string, array<string, mixed>}> */
            public array $events = [];

            public function record(string $event, array $context = []): void
            {
                $this->events[] = [$event, $context];
            }
        };
        $this->app->instance(\App\Support\Audit\AuditRecorder::class, $recorder);

        $user = User::factory()->create();
        $m = app(MembershipService::class)->grant($user, 'customer', null);
        app(MembershipService::class)->revoke($m, null, 'reason');

        $names = array_column($recorder->events, 0);
        $this->assertContains('membership.granted', $names);
        $this->assertContains('membership.revoked', $names);
        $this->assertStringNotContainsString($user->phone, (string) json_encode($recorder->events));
    }
}
