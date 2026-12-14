<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Services\MembershipDirectory;
use App\Modules\Roles\Authorization\ActingContextResolver;
use App\Modules\Roles\Services\AudienceRoleMap;
use App\Modules\Roles\Support\AuthzException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/** Reads and changes the acting-organisation SELECTION of one token. It never grants authority. */
final class ContextService
{
    public function __construct(
        private readonly MembershipDirectory $directory,
        private readonly AudienceRoleMap $map,
        private readonly ActingContextResolver $resolver,
        private readonly AuditRecorder $audit,
    ) {
    }

    /** @return array<string, mixed> */
    public function describe(User $user, PersonalAccessToken $token, Audience $audience): array
    {
        $memberships = $this->directory->eligible($user, $audience);
        $isOrg = $this->map->isOrganizationAudience($audience);

        $available = $isOrg
            ? $memberships->groupBy('organization_id')->map(fn ($group) => [
                'id' => $group->first()->organization->id,
                'name' => $group->first()->organization->name,
                'type' => $group->first()->organization->type,
                'roles' => $group->map(fn ($m) => $m->role->key)->values()->all(),
            ])->values()->all()
            : [];

        $selected = $isOrg ? $memberships->where('organization_id', $token->acting_organization_id)->values() : $memberships;
        $acting = ($isOrg && $selected->isNotEmpty()) ? $selected->first()->organization : null;

        $permissions = array_keys($this->resolver->permissionsFor($selected));
        sort($permissions);

        return [
            'audience' => $audience->value,
            'acting_organization' => $acting === null ? null : ['id' => $acting->id, 'name' => $acting->name, 'type' => $acting->type],
            'available_organizations' => $available,
            'roles' => $selected->map(fn ($m) => $m->role->key)->unique()->values()->all(),
            'permissions' => $isOrg && $acting === null ? [] : $permissions,
        ];
    }

    public function switchTo(User $user, PersonalAccessToken $token, Audience $audience, int $organizationId): void
    {
        if (! $this->map->isOrganizationAudience($audience)) {
            throw new AuthzException('acting_organization_not_applicable', 422);
        }

        DB::transaction(function () use ($user, $token, $audience, $organizationId): void {
            // Locks: user row first (serialises with membership changes and logins), then the organisation row.
            User::query()->whereKey($user->getKey())->sharedLock()->first();
            $organization = Organization::query()->whereKey($organizationId)->sharedLock()->first();

            $eligible = $organization === null ? collect() : $this->directory->eligible($user, $audience)->where('organization_id', $organizationId);

            // Not a member (or not for this audience): indistinguishable from "does not exist".
            abort_if($eligible->isEmpty(), 404);

            DB::table('personal_access_tokens')->where('id', $token->getKey())->update(['acting_organization_id' => $organizationId]);
        });

        $this->audit->record('context.switched', ['subject_user_id' => $user->getKey(), 'organization_id' => $organizationId, 'audience' => $audience->value, 'token_id' => $token->getKey()]);
    }

    public function clear(User $user, PersonalAccessToken $token): void
    {
        DB::table('personal_access_tokens')->where('id', $token->getKey())->update(['acting_organization_id' => null]);
        $this->audit->record('context.cleared', ['subject_user_id' => $user->getKey(), 'token_id' => $token->getKey()]);
    }
}
