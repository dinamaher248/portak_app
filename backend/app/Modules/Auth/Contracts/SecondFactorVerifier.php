<?php

declare(strict_types=1);

namespace App\Modules\Auth\Contracts;

use App\Models\User;
use App\Modules\Auth\DTO\ChallengeResult;
use App\Modules\Auth\Models\AuthChallenge;

/**
 * Method-independent second-factor hook. NO method or provider is chosen (O17): the application
 * binds no implementation, and tests bind a fake.
 */
interface SecondFactorVerifier
{
    /** Opaque identifier shown to the client; the API does not interpret it. */
    public function method(): string;

    public function isAvailableFor(User $user): bool;

    /** Issue (or re-issue) a challenge. Must be quick: it runs while the challenge row is locked. */
    public function challenge(User $user, AuthChallenge $challenge): ChallengeResult;

    /**
     * Verify a proof against the SERVER-SIDE state loaded (and decrypted) by the framework.
     * Never receives client-supplied state. Must be quick and must not throw for a wrong proof.
     *
     * @param  array<string, mixed>  $serverState
     */
    public function verify(User $user, AuthChallenge $challenge, array $serverState, string $proof): bool;
}
