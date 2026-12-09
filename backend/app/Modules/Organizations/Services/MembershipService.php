<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Services;

use App\Models\User;
use App\Modules\Auth\Services\TokenContextReconciler;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Models\OrganizationMembership;
use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Roles\Models\Role;
use App\Modules\Roles\Support\AuthzException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Membership lifecycle. Every mutation runs in ONE transaction that first locks the member's user row
 * (the same lock logins and context switches take), so changes, logins and switches serialise per user.
 *
 * Guard rails (D-13): no self-grant/revoke, grantors cannot hand out permissions they do not hold,
 * platform roles need the protected platform-membership permission, the last active super_admin is protected.
 * Pass `$by = null` only for the console bootstrap.
 */
final class MembershipService
{
    public function __construct(
        private readonly TokenContextReconciler $tokens,
        private readonly AuditRecorder $audit,
    ) {
    }

    public function grant(User $user, string $roleKey, ?Organization $organization, ?ActingContext $by = null): OrganizationMembership
    {
        try {
            return DB::transaction(function () use ($user, $roleKey, $organization, $by): OrganizationMembership {
                $this->lockUser($user);

                $role = Role::query()->where('key', $roleKey)->first() ?? throw new AuthzException('role_not_found', 404);

                $this->assertShape($role, $organization);

                if ($by !== null) {
                    $this->assertMayGrant($role, $by, $user);
                }

                $exists = OrganizationMembership::query()
                    ->where('user_id', $user->getKey())->where('role_id', $role->getKey())
                    ->where('organization_id', $organization?->getKey())->where('status', '<>', 'revoked')->exists();
                if ($exists) {
                    throw new AuthzException('membership_exists', 409);
                }

                $membership = OrganizationMembership::query()->create([
                    'user_id' => $user->getKey(),
                    'organization_id' => $organization?->getKey(),
                    'role_id' => $role->getKey(),
                    'scope' => $role->scope,
                    'status' => 'active',
                    'granted_by' => $by?->user->getKey(),
                ]);

                $this->audit->record('membership.granted', [
                    'actor_user_id' => $by?->user->getKey(), 'subject_user_id' => $user->getKey(),
                    'organization_id' => $organization?->getKey(), 'membership_id' => $membership->getKey(), 'role' => $roleKey,
                ]);

                return $membership;
            });
        } catch (UniqueConstraintViolationException) {
            // Lost a race against an identical concurrent grant: the partial unique index is the arbiter.
            throw new AuthzException('membership_exists', 409);
        }
    }

    public function suspend(OrganizationMembership $membership, ?ActingContext $by): OrganizationMembership
    {
        return $this->change($membership, $by, 'suspended', null);
    }

    public function reactivate(OrganizationMembership $membership, ?ActingContext $by): OrganizationMembership
    {
        return $this->change($membership, $by, 'active', null);
    }

    public function revoke(OrganizationMembership $membership, ?ActingContext $by, ?string $reason = null): OrganizationMembership
    {
        return $this->change($membership, $by, 'revoked', $reason);
    }

    private function change(OrganizationMembership $membership, ?ActingContext $by, string $to, ?string $reason): OrganizationMembership
    {
        return DB::transaction(function () use ($membership, $by, $to, $reason): OrganizationMembership {
            $user = User::query()->whereKey($membership->user_id)->lockForUpdate()->firstOrFail();

            // A membership's role never changes, so it can be read unlocked to decide the lock order.
            $role = Role::query()->findOrFail(
                OrganizationMembership::query()->whereKey($membership->getKey())->firstOrFail()->role_id
            );

            // Fixed global lock order (prevents deadlocks): user row, then ALL active super_admin rows in id
            // order (only for that role), then the target row. Never target-first.
            $superAdmins = $role->key === 'super_admin' ? $this->lockActiveSuperAdmins($role) : null;
            $current = OrganizationMembership::query()->whereKey($membership->getKey())->lockForUpdate()->firstOrFail();

            if ($current->status === 'revoked') {
                throw new AuthzException('already_revoked', 409);
            }

            if ($current->status === $to) {
                throw new AuthzException('invalid_status_transition', 409);
            }

            if ($by !== null) {
                if ($by->user->getKey() === $current->user_id) {
                    throw new AuthzException('self_membership_change', 403);
                }
                $permission = $role->scope === 'platform' ? 'organizations.platform_membership.revoke' : 'organizations.membership.revoke';
                if (! $by->can($permission)) {
                    throw new AuthzException('permission_denied', 403);
                }
            }

            if ($to !== 'active' && $current->status === 'active') {
                if ($superAdmins !== null && ! $superAdmins->contains($current->getKey())) {
                    // Became active between the two locks (a concurrent reactivation): re-read under lock.
                    $superAdmins = $this->lockActiveSuperAdmins($role);
                }
                $this->assertNotLastSuperAdmin($role, $current, $superAdmins);
            }

            $current->status = $to;
            if ($to === 'revoked') {
                $current->revoked_at = now();
                $current->revoked_by = $by?->user->getKey();
                $current->revoke_reason = $reason === null ? null : mb_substr($reason, 0, 255);
            }
            $current->save();

            // Authority shrank: tidy tokens in the same transaction (live checks stay authoritative).
            $this->tokens->reconcileUser($user);

            $this->audit->record('membership.'.$to, [
                'actor_user_id' => $by?->user->getKey(), 'subject_user_id' => $current->user_id,
                'organization_id' => $current->organization_id, 'membership_id' => $current->getKey(), 'role' => $role->key,
            ]);

            return $current;
        });
    }

    private function lockUser(User $user): void
    {
        User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
    }

    private function assertShape(Role $role, ?Organization $organization): void
    {
        if ($role->scope === 'organization') {
            if ($organization === null || $organization->type !== $role->organization_type) {
                throw new AuthzException('role_organization_mismatch', 422);
            }
            if (in_array($organization->status, ['suspended', 'closed'], true)) {
                throw new AuthzException('organization_unavailable', 409);
            }

            return;
        }

        if ($organization !== null) {
            throw new AuthzException('role_organization_mismatch', 422);
        }
    }

    private function assertMayGrant(Role $role, ActingContext $by, User $target): void
    {
        if ($by->user->getKey() === $target->getKey()) {
            throw new AuthzException('self_membership_change', 403);
        }

        $needed = $role->scope === 'platform' ? 'organizations.platform_membership.grant' : 'organizations.membership.grant';
        if (! $by->can($needed)) {
            throw new AuthzException('permission_denied', 403);
        }

        // Hard rule 4: a grantor cannot hand out a permission they do not hold themselves.
        $rolePermissions = DB::table('permission_role')->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('permission_role.role_id', $role->getKey())->pluck('permissions.key');
        foreach ($rolePermissions as $permission) {
            if (! $by->can($permission)) {
                throw new AuthzException('permission_not_grantable', 403);
            }
        }
    }

    /** @return \Illuminate\Support\Collection<int, int> ids of active super_admin rows, locked in id order */
    private function lockActiveSuperAdmins(Role $role): \Illuminate\Support\Collection
    {
        return OrganizationMembership::query()->where('role_id', $role->getKey())->where('status', 'active')
            ->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /** @param \Illuminate\Support\Collection<int, int>|null $active the locked set from lockActiveSuperAdmins */
    private function assertNotLastSuperAdmin(Role $role, OrganizationMembership $target, ?\Illuminate\Support\Collection $active): void
    {
        if ($role->key !== 'super_admin' || $active === null) {
            return;
        }

        if ($active->count() <= 1 && $active->contains($target->getKey())) {
            throw new AuthzException('last_super_admin', 409);
        }
    }
}
