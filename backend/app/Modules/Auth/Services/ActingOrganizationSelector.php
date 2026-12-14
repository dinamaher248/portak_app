<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Organizations\Services\MembershipDirectory;
use App\Modules\Roles\Services\AudienceRoleMap;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/** Login-time convenience (D-10): select the acting organisation only when exactly one is eligible. */
final class ActingOrganizationSelector
{
    public function __construct(
        private readonly MembershipDirectory $directory,
        private readonly AudienceRoleMap $map,
    ) {
    }

    public function autoSelect(User $user, PersonalAccessToken $token, Audience $audience): void
    {
        if (! $this->map->isOrganizationAudience($audience)) {
            return;
        }

        $ids = $this->directory->eligible($user, $audience)->pluck('organization_id')->unique()->values();

        if ($ids->count() === 1) {
            DB::table('personal_access_tokens')->where('id', $token->getKey())->update(['acting_organization_id' => $ids->first()]);
            $token->acting_organization_id = $ids->first();
        }
    }
}
