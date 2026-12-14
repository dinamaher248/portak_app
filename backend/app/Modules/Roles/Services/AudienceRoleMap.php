<?php

declare(strict_types=1);

namespace App\Modules\Roles\Services;

use App\Modules\Auth\Enums\Audience;

/** Which roles are valid for which token audience (config-driven, docs/03 §5). */
final class AudienceRoleMap
{
    /** @return list<string> */
    public function rolesFor(Audience $audience): array
    {
        return array_values((array) config('portak_authorization.audience_roles.'.$audience->value, []));
    }

    /** True when requests of this audience act inside one organisation. */
    public function isOrganizationAudience(Audience $audience): bool
    {
        return in_array($audience->value, (array) config('portak_authorization.organization_audiences', []), true);
    }
}
