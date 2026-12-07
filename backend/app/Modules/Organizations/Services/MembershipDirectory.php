<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Services;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Organizations\Models\OrganizationMembership;
use App\Modules\Roles\Services\AudienceRoleMap;
use Illuminate\Database\Eloquent\Collection;

/** Read side of memberships: which LIVE memberships make a user eligible for an audience. */
final class MembershipDirectory
{
    public function __construct(private readonly AudienceRoleMap $map)
    {
    }

    /**
     * Active memberships whose role is valid for the audience and whose organisation (if any) is active.
     *
     * @return Collection<int, OrganizationMembership>
     */
    public function eligible(User $user, Audience $audience): Collection
    {
        $roleKeys = $this->map->rolesFor($audience);

        if ($roleKeys === []) {
            return new Collection();
        }

        return OrganizationMembership::query()
            ->select('organization_memberships.*')
            ->join('roles', 'roles.id', '=', 'organization_memberships.role_id')
            ->leftJoin('organizations', 'organizations.id', '=', 'organization_memberships.organization_id')
            ->where('organization_memberships.user_id', $user->getKey())
            ->where('organization_memberships.status', 'active')
            ->whereIn('roles.key', $roleKeys)
            ->where(function ($q): void {
                $q->whereNull('organization_memberships.organization_id')->orWhere('organizations.status', 'active');
            })
            ->orderBy('organization_memberships.id')
            ->with(['role', 'organization'])
            ->get();
    }

    public function isEligible(User $user, Audience $audience): bool
    {
        return $this->eligible($user, $audience)->isNotEmpty();
    }
}
