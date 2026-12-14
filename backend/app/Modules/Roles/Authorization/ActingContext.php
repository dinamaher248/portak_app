<?php

declare(strict_types=1);

namespace App\Modules\Roles\Authorization;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Organizations\Models\Organization;
use Illuminate\Support\Collection;

/**
 * Immutable, per-request authority of one token: derived from LIVE rows, never from the client.
 * Permissions are the union of the roles that are valid for the token's audience.
 */
final class ActingContext
{
    /**
     * @param  Collection<int, \App\Modules\Organizations\Models\OrganizationMembership>  $memberships
     * @param  array<string, true>  $permissions
     */
    public function __construct(
        public readonly User $user,
        public readonly Audience $audience,
        public readonly ?Organization $organization,
        public readonly Collection $memberships,
        private readonly array $permissions,
    ) {
    }

    public function can(string $permission): bool
    {
        return isset($this->permissions[$permission]);
    }

    /** @return list<string> */
    public function permissions(): array
    {
        $keys = array_keys($this->permissions);
        sort($keys);

        return $keys;
    }

    /** @return list<string> */
    public function roleKeys(): array
    {
        return $this->memberships->map(fn ($m) => $m->role->key)->unique()->values()->all();
    }
}
