<?php

declare(strict_types=1);

namespace App\Modules\Transport\Support;

use Illuminate\Support\Facades\DB;

/** Active members of an organisation holding one of the given roles (for notifications). */
final class OrgUsers
{
    /**
     * @param  list<string>  $roleKeys
     * @return list<int>
     */
    public static function withRoles(int $organizationId, array $roleKeys): array
    {
        return DB::table('organization_memberships as m')->join('roles as r', 'r.id', '=', 'm.role_id')
            ->where('m.organization_id', $organizationId)->where('m.status', 'active')->whereIn('r.key', $roleKeys)
            ->pluck('m.user_id')->map(fn ($v): int => (int) $v)->unique()->values()->all();
    }
}
