<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Organizations\Services\MembershipDirectory;
use App\Modules\Roles\Services\AudienceRoleMap;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Facades\DB;

/**
 * Defence in depth after authority changes (D-11). Correctness NEVER depends on this: every request
 * re-derives its context from live rows. Call it inside the transaction that changed the authority.
 *  - a token left with no eligible membership for its audience is deleted;
 *  - an acting organisation that is no longer eligible is cleared.
 */
final class TokenContextReconciler
{
    public function __construct(
        private readonly TokenClaimsInspector $inspector,
        private readonly MembershipDirectory $directory,
        private readonly AudienceRoleMap $map,
        private readonly AuditRecorder $audit,
    ) {
    }

    public function revokeAllTokens(User $user): void
    {
        $count = $user->tokens()->delete();
        $this->audit->record('tokens.revoked_all', ['subject_user_id' => $user->getKey(), 'count' => $count]);
    }

    public function reconcileUser(User $user): void
    {
        $deleted = 0;

        foreach ($user->tokens()->get() as $token) {
            $claims = $this->inspector->inspect($token);

            if ($claims === null) {
                $token->delete();
                $deleted++;

                continue;
            }

            $eligible = $this->directory->eligible($user, $claims->audience);

            if ($eligible->isEmpty()) {
                $token->delete();
                $deleted++;

                continue;
            }

            $acting = $token->acting_organization_id;
            $valid = $this->map->isOrganizationAudience($claims->audience)
                ? $acting === null || $eligible->contains('organization_id', $acting)
                : $acting === null;

            if (! $valid) {
                DB::table('personal_access_tokens')->where('id', $token->getKey())->update(['acting_organization_id' => null]);
            }
        }

        if ($deleted > 0) {
            $this->audit->record('tokens.revoked_ineligible', ['subject_user_id' => $user->getKey(), 'count' => $deleted]);
        }
    }

    /** After an organisation changed status: reconcile every user holding a token that acts in it. */
    public function reconcileOrganization(int $organizationId): void
    {
        // Users whose token selects the organisation (a request may already have cleared the selection) plus
        // every user holding a membership in it.
        $userIds = DB::table('personal_access_tokens')->where('acting_organization_id', $organizationId)
            ->where('tokenable_type', (new User())->getMorphClass())->pluck('tokenable_id')
            ->merge(DB::table('organization_memberships')->where('organization_id', $organizationId)->pluck('user_id'))
            ->unique()->values();

        foreach (User::query()->whereIn('id', $userIds)->get() as $user) {
            $this->reconcileUser($user);
        }
    }
}
