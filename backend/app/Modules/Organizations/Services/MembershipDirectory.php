<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Services;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Organizations\Models\OrganizationMembership;
use App\Modules\Roles\Services\AudienceRoleMap;
use App\Support\Database\RlsSession;
use Illuminate\Database\Eloquent\Collection;

/** Read side of memberships: which LIVE memberships make a user eligible for an audience. */
final class MembershipDirectory
{
    public function __construct(private readonly AudienceRoleMap $map, private readonly RlsSession $rls)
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

        // organization_memberships is protected by row-level security: evaluating THIS user's authority needs their own
        // rows (app.subject_user), also during login, before any acting context exists.
        return $this->rls->withSubject((int) $user->getKey(), fn (): Collection => $this->query($user, $roleKeys));
    }

    /**
     * @param  list<string>  $roleKeys
     * @return Collection<int, OrganizationMembership>
     */
    private function query(User $user, array $roleKeys): Collection
    {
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
