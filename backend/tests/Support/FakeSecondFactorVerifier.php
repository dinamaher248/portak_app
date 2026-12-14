<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use App\Modules\Auth\Contracts\SecondFactorVerifier;
use App\Modules\Auth\DTO\ChallengeResult;
use App\Modules\Auth\Models\AuthChallenge;
use RuntimeException;

/** Method-less fake: the expected proof lives ONLY in server-side state. It is not an MFA method. */
final class FakeSecondFactorVerifier implements SecondFactorVerifier
{
    public bool $available = true;

    public bool $throwOnVerify = false;

    public function method(): string
    {
        return 'fake';
    }

    public function isAvailableFor(User $user): bool
    {
        return $this->available;
    }

    public function challenge(User $user, AuthChallenge $challenge): ChallengeResult
    {
        return new ChallengeResult(['hint' => 'enter-the-fake-proof'], ['expected' => 'proof-'.bin2hex(random_bytes(6))]);
    }

    public function verify(User $user, AuthChallenge $challenge, array $serverState, string $proof): bool
    {
        if ($this->throwOnVerify) {
            throw new RuntimeException('simulated verifier fault');
        }

        return isset($serverState['expected']) && hash_equals((string) $serverState['expected'], $proof);
    }
}
