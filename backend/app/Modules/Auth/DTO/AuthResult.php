<?php

declare(strict_types=1);

namespace App\Modules\Auth\DTO;

use App\Models\User;
use App\Modules\Auth\Enums\Assurance;
use App\Modules\Auth\Enums\Audience;
use Laravel\Sanctum\NewAccessToken;

final readonly class AuthResult
{
    /** @param array<string, mixed>|null $challenge client-facing pending challenge (no server state) */
    private function __construct(
        public string $status,
        public User $user,
        public ?NewAccessToken $token = null,
        public ?Audience $audience = null,
        public ?Assurance $assurance = null,
        public ?array $challenge = null,
    ) {
    }

    public static function authenticated(User $user, NewAccessToken $token, Audience $audience, Assurance $assurance): self
    {
        return new self('authenticated', $user, $token, $audience, $assurance);
    }

    /** @param array<string, mixed> $challenge */
    public static function secondFactorRequired(User $user, array $challenge): self
    {
        return new self('second_factor_required', $user, challenge: $challenge);
    }
}
