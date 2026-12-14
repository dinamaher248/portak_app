<?php

declare(strict_types=1);

namespace App\Modules\Roles\Authorization;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Organizations\Services\MembershipDirectory;
use App\Modules\Roles\Services\AudienceRoleMap;
use App\Modules\Roles\Support\AuthzException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Builds the ActingContext from the database on every request. The token's acting_organization_id is only
 * a SELECTION: it is honoured only while the user is active, the organisation is active and a live
 * membership with an audience-valid role exists. Selecting an organisation never grants anything.
 */
final class ActingContextResolver
{
    public function __construct(
        private readonly MembershipDirectory $directory,
        private readonly AudienceRoleMap $map,
    ) {
    }

    public function resolve(User $user, PersonalAccessToken $token, Audience $audience): ActingContext
    {
        $memberships = $this->directory->eligible($user, $audience);
        $organization = null;

        if ($this->map->isOrganizationAudience($audience)) {
            $actingId = $token->acting_organization_id;

            if ($actingId === null) {
                throw new AuthzException($memberships->isEmpty() ? 'audience_not_eligible' : 'acting_organization_required', 403);
            }

            if ($memberships->isEmpty()) {
                throw new AuthzException('audience_not_eligible', 403);
            }

            $memberships = $memberships->where('organization_id', $actingId)->values();

            if ($memberships->isEmpty()) {
                // The selection is no longer valid: drop it so clients are told to choose again.
                DB::table('personal_access_tokens')->where('id', $token->getKey())->update(['acting_organization_id' => null]);

                throw new AuthzException('acting_organization_invalid', 403);
            }

            $organization = $memberships->first()->organization;
        } elseif ($memberships->isEmpty()) {
            throw new AuthzException('audience_not_eligible', 403);
        }

        return new ActingContext($user, $audience, $organization, new Collection($memberships->all()), $this->permissionsFor($memberships));
    }

    /**
     * @param  iterable<\App\Modules\Organizations\Models\OrganizationMembership>  $memberships
     * @return array<string, true>
     */
    public function permissionsFor(iterable $memberships): array
    {
        $roleIds = [];
        foreach ($memberships as $membership) {
            $roleIds[] = $membership->role_id;
        }

        if ($roleIds === []) {
            return [];
        }

        $keys = DB::table('permission_role')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->whereIn('permission_role.role_id', array_unique($roleIds))
            ->pluck('permissions.key')
            ->all();

        return array_fill_keys($keys, true);
    }
}
