<?php

declare(strict_types=1);

namespace App\Modules\Users\Services;

use App\Models\User;
use App\Modules\Auth\Services\TokenContextReconciler;
use App\Modules\Auth\Support\LoginIdentifier;
use App\Modules\Organizations\Models\OrganizationMembership;
use App\Modules\Roles\Models\Role;
use App\Modules\Roles\Support\AuthzException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Staff-created account shells (no self-registration: O47) and account suspension. */
final class UserAdminService
{
    public function __construct(
        private readonly TokenContextReconciler $tokens,
        private readonly AuditRecorder $audit,
    ) {
    }

    /** Phone (and the optional email) are verified later, by the owner's first OTP login on that channel. */
    public function create(string $phone, string $name, ?string $locale, int $actorId, ?string $email = null): User
    {
        try {
            $user = DB::transaction(function () use ($phone, $name, $locale, $email): User {
                if (User::query()->where('phone', $phone)->exists()) {
                    throw new AuthzException('user_exists', 409);
                }

                $email = $email === null ? null : LoginIdentifier::normaliseEmail($email);
                if ($email !== null && User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                    throw new AuthzException('user_exists', 409);
                }

                return User::query()->create(['phone' => $phone, 'email' => $email, 'name' => $name, 'locale' => $locale ?? config('app.locale')])->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new AuthzException('user_exists', 409);
        }

        $this->audit->record('user.created', ['actor_user_id' => $actorId, 'subject_user_id' => $user->getKey()]);

        return $user;
    }

    public function suspend(User $target, User $actor): User
    {
        if ($target->getKey() === $actor->getKey()) {
            throw new AuthzException('self_membership_change', 403);
        }

        return DB::transaction(function () use ($target, $actor): User {
            $user = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();

            if ($user->status === 'suspended') {
                throw new AuthzException('invalid_status_transition', 409);
            }

            $this->assertNotLastSuperAdmin($user);
            $this->assertNotLastOrganizationOwner($user);

            $user->status = 'suspended';
            $user->save();
            $this->tokens->revokeAllTokens($user); // same transaction: no token can outlive the suspension

            $this->audit->record('user.suspended', ['actor_user_id' => $actor->getKey(), 'subject_user_id' => $user->getKey()]);

            return $user;
        });
    }

    public function reactivate(User $target, User $actor): User
    {
        return DB::transaction(function () use ($target, $actor): User {
            $user = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();

            if ($user->status !== 'suspended') {
                throw new AuthzException('invalid_status_transition', 409);
            }

            $user->status = 'active';
            $user->save();
            $this->audit->record('user.reactivated', ['actor_user_id' => $actor->getKey(), 'subject_user_id' => $user->getKey()]);

            return $user;
        });
    }

    private function assertNotLastSuperAdmin(User $user): void
    {
        $roleId = Role::query()->where('key', 'super_admin')->value('id');
        if ($roleId === null) {
            return;
        }

        // Lock the whole set first; count in a SECOND statement (fresh snapshot) so a concurrent suspension that
        // committed while we waited for the lock is seen. Only holders whose USER is active count.
        $locked = OrganizationMembership::query()->where('role_id', $roleId)->where('status', 'active')->orderBy('id')->lockForUpdate()->pluck('id');
        $active = $this->activeHolders($locked);

        if ($active->count() <= 1 && $active->contains('user_id', $user->getKey())) {
            throw new AuthzException('last_super_admin', 409);
        }
    }

    /** D3-08: suspending the user must not leave an organisation without an active owner. Locks sets in organisation order. */
    private function assertNotLastOrganizationOwner(User $user): void
    {
        $ownerRoleIds = Role::query()->whereIn('key', array_values((array) config('portak_authorization.organization_owner_roles')))->pluck('id');

        $mine = OrganizationMembership::query()->whereIn('role_id', $ownerRoleIds)->where('user_id', $user->getKey())
            ->where('status', 'active')->orderBy('organization_id')->get(['id', 'role_id', 'organization_id']);

        foreach ($mine as $membership) {
            $locked = OrganizationMembership::query()->where('role_id', $membership->role_id)->where('organization_id', $membership->organization_id)
                ->where('status', 'active')->orderBy('id')->lockForUpdate()->pluck('id');

            if ($this->activeHolders($locked)->count() <= 1) {
                throw new AuthzException('last_organization_owner', 409);
            }
        }
    }

    /**
     * Holders (membership id, user id) among the already-locked ids whose user account is active. A separate statement
     * after the lock, so it sees what concurrent transactions committed while this one waited.
     *
     * @param  \Illuminate\Support\Collection<int, int>  $lockedIds
     * @return \Illuminate\Support\Collection<int, OrganizationMembership>
     */
    private function activeHolders(\Illuminate\Support\Collection $lockedIds): \Illuminate\Support\Collection
    {
        return OrganizationMembership::query()->whereIn('id', $lockedIds)
            ->whereIn('user_id', User::query()->where('status', 'active')->select('id'))->get(['id', 'user_id']);
    }
}
