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
    public function __construct(private readonly ActingOrganizationSelector $selector)
    {
    }

    public function issue(User $user, Audience $audience, Assurance $assurance, string $deviceName): NewAccessToken
    {
        $abilities = [$audience->ability(), $assurance->ability()];

        if (in_array('*', $abilities, true) || count($abilities) !== 2) {
            throw new LogicException('Tokens must carry exactly an audience and an assurance ability.');
        }

        $token = $user->createToken(
            Str::limit($deviceName, 100, ''),
            $abilities,
            now()->addMinutes((int) config('portak_auth.token.ttl_minutes')),
        );

        // The acting organisation is a selection stored on the token row, never an ability.
        $this->selector->autoSelect($user, $token->accessToken, $audience);

        return $token;
    }
}
