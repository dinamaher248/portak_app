<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Auth\DTO\TokenClaims;
use App\Modules\Auth\Enums\Assurance;
use App\Modules\Auth\Enums\Audience;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Exact reading of a token's abilities. Deliberately NOT Sanctum's tokenCan()/abilities middleware,
 * which treat the wildcard "*" as matching everything. A token is valid only if it holds exactly two
 * string abilities: one known audience ability and one known assurance ability, and nothing else.
 */
final class TokenClaimsInspector
{
    public function inspect(mixed $token): ?TokenClaims
    {
        if (! $token instanceof PersonalAccessToken) {
            return null;
        }

        $abilities = $token->abilities;

        if (! is_array($abilities) || count($abilities) !== 2) {
            return null;
        }

        $audience = null;
        $assurance = null;

        foreach ($abilities as $ability) {
            if (! is_string($ability) || $ability === '*') {
                return null;
            }

            if (($found = Audience::fromAbility($ability)) !== null) {
                if ($audience !== null) {
                    return null;
                }
                $audience = $found;

                continue;
            }

            if (($found = Assurance::fromAbility($ability)) !== null) {
                if ($assurance !== null) {
                    return null;
                }
                $assurance = $found;

                continue;
            }

            return null; // unknown or extra ability
        }

        return ($audience !== null && $assurance !== null) ? new TokenClaims($audience, $assurance) : null;
    }
}
