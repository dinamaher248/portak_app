<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Enums\Assurance;
use App\Modules\Auth\Enums\Audience;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;
use LogicException;

/**
 * The ONLY code path that creates access tokens. Every token has exactly two abilities: the exact
 * audience ability and exactly one assurance ability. The wildcard "*" is never issued.
 */
final class TokenIssuer
{
    public function issue(User $user, Audience $audience, Assurance $assurance, string $deviceName): NewAccessToken
    {
        $abilities = [$audience->ability(), $assurance->ability()];

        if (in_array('*', $abilities, true) || count($abilities) !== 2) {
            throw new LogicException('Tokens must carry exactly an audience and an assurance ability.');
        }

        return $user->createToken(
            Str::limit($deviceName, 100, ''),
            $abilities,
            now()->addMinutes((int) config('portak_auth.token.ttl_minutes')),
        );
    }
}
