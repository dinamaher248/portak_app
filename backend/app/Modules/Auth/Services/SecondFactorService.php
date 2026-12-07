<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Contracts\AuthEventRecorder;
use App\Modules\Auth\Contracts\SecondFactorVerifier;
use App\Modules\Auth\DTO\AuthResult;
use App\Modules\Auth\Enums\Assurance;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Models\AuthChallenge;
use App\Modules\Auth\Support\AuthException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Pending-authentication lifecycle (method-independent).
 *
 * Concurrency rules: every operation locks the challenge row (FOR UPDATE) and only moves a PENDING
 * challenge forward with a conditional update; outcomes are returned (not thrown) from inside the
 * transaction so attempt counters and terminal states commit. Verifier state that cannot be decrypted
 * or is missing makes the challenge fail closed: it is marked failed and no token is issued.
 */
class SecondFactorService
{
    public function __construct(
        private readonly SecondFactorPolicy $policy,
        private readonly AudienceEligibility $eligibility,
        private readonly TokenIssuer $tokens,
        private readonly AuthEventRecorder $events,
    ) {
    }

    /**
     * Create the pending challenge. MUST run inside the caller's transaction (the one that consumed the OTP).
     *
     * @return array<string, mixed> client-facing challenge (no server state)
     */
    public function start(User $user, Audience $audience, string $deviceName, ?string $ip): array
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('SecondFactorService::start() must run inside a database transaction.');
        }

        $verifier = $this->policy->verifier() ?? throw new RuntimeException('No second-factor verifier is registered.');

        $challenge = AuthChallenge::query()->create([
            'id' => AuthChallenge::newId(),
            'user_id' => $user->getKey(),
            'audience' => $audience->value,
            'device_name' => $deviceName,
            'state' => AuthChallenge::STATE_PENDING,
            'second_factor_method' => $verifier->method(),
            'attempts' => 0,
            'resends' => 0,
            'expires_at' => now()->addSeconds((int) config('portak_auth.second_factor.challenge_ttl_seconds')),
            'ip' => $ip,
        ]);

        $payload = $this->issueChallenge($verifier, $user, $challenge);

        return $this->present($challenge, $payload);
    }

    /** Verify the proof and complete the authentication atomically. Exactly one token per challenge. */
    public function complete(string $challengeId, string $proof): AuthResult
    {
        $outcome = DB::transaction(function () use ($challengeId, $proof): array {
            $challenge = AuthChallenge::query()->whereKey($challengeId)->lockForUpdate()->first();

            if ($challenge === null || $challenge->state !== AuthChallenge::STATE_PENDING) {
                return ['gone'];
            }

            if ($challenge->expires_at->lte(now())) {
                $this->transition($challenge->id, AuthChallenge::STATE_EXPIRED);

                return ['gone'];
            }

            $user = User::query()->whereKey($challenge->user_id)->sharedLock()->first();
            $verifier = $this->policy->verifier();
            $audience = Audience::tryFrom((string) $challenge->audience);

            if ($user === null || $user->status !== 'active' || $verifier === null || $audience === null
                || ! $this->eligibility->isEligible($user, $audience)
                || ! $verifier->isAvailableFor($user) || $challenge->second_factor_method !== $verifier->method()) {
                $this->transition($challenge->id, AuthChallenge::STATE_FAILED);

                return ['gone'];
            }

            // Fail closed: undecryptable, missing or malformed server-side state never falls back to anything.
            $state = $this->loadState($challenge);
            if ($state === null) {
                $this->transition($challenge->id, AuthChallenge::STATE_FAILED);

                return ['gone'];
            }

            $max = (int) config('portak_auth.second_factor.max_attempts');
            if ($challenge->attempts >= $max) {
                $this->transition($challenge->id, AuthChallenge::STATE_FAILED);

                return ['gone'];
            }

            try {
                $valid = $verifier->verify($user, $challenge, $state, $proof);
            } catch (Throwable $e) {
                Log::error('Second-factor verification error', ['exception' => $e::class]);
                $valid = false; // a verifier fault is a failed verification, never a pass
            }

            if (! $valid) {
                AuthChallenge::query()->whereKey($challenge->id)->where('state', AuthChallenge::STATE_PENDING)
                    ->update(['attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);

                if ($challenge->attempts + 1 >= $max) {
                    $this->transition($challenge->id, AuthChallenge::STATE_FAILED);
                }

                return ['invalid'];
            }

            // pending -> completed is a conditional update; the token is created in the SAME transaction.
            if (! $this->transition($challenge->id, AuthChallenge::STATE_COMPLETED, ['completed_at' => now()])) {
                throw new RuntimeException('Auth challenge was not pending at completion time.');
            }

            $token = $this->tokens->issue($user, $audience, Assurance::Verified, (string) $challenge->device_name);

            return ['ok', $user, $token, $audience, $challenge->id];
        });

        if ($outcome[0] === 'invalid') {
            $this->events->record('second_factor.failed', ['challenge_id' => $challengeId]);

            throw new AuthException('second_factor_invalid', 422);
        }

        if ($outcome[0] !== 'ok') {
            throw new AuthException('auth_challenge_expired', 410);
        }

        [, $user, $token, $audience] = $outcome;
        $this->events->record('login.succeeded', [
            'user_id' => $user->getKey(), 'audience' => $audience->value, 'assurance' => Assurance::Verified->value,
        ]);

        return AuthResult::authenticated($user, $token, $audience, Assurance::Verified);
    }

    /**
     * Re-issue the challenge (for methods that deliver one). Only a PENDING, unexpired challenge can be
     * resent; it never extends expiry and never resets the attempt counter.
     *
     * @return array<string, mixed>
     */
    public function resend(string $challengeId): array
    {
        $outcome = DB::transaction(function () use ($challengeId): array {
            $challenge = AuthChallenge::query()->whereKey($challengeId)->lockForUpdate()->first();

            if ($challenge === null || $challenge->state !== AuthChallenge::STATE_PENDING) {
                return ['gone'];
            }

            if ($challenge->expires_at->lte(now())) {
                $this->transition($challenge->id, AuthChallenge::STATE_EXPIRED);

                return ['gone'];
            }

            $user = User::query()->whereKey($challenge->user_id)->sharedLock()->first();
            $verifier = $this->policy->verifier();
            $audience = Audience::tryFrom((string) $challenge->audience);

            if ($user === null || $user->status !== 'active' || $verifier === null || $audience === null
                || ! $this->eligibility->isEligible($user, $audience)
                || ! $verifier->isAvailableFor($user) || $challenge->second_factor_method !== $verifier->method()) {
                $this->transition($challenge->id, AuthChallenge::STATE_FAILED);

                return ['gone'];
            }

            if ($challenge->resends >= (int) config('portak_auth.second_factor.max_resends')) {
                return ['limit'];
            }

            if ($challenge->last_sent_at !== null
                && $challenge->last_sent_at->gt(now()->subSeconds((int) config('portak_auth.second_factor.resend_cooldown_seconds')))) {
                return ['cooldown'];
            }

            $payload = $this->issueChallenge($verifier, $user, $challenge, resend: true);

            return ['ok', $this->present($challenge, $payload)];
        });

        return match ($outcome[0]) {
            'ok' => $outcome[1],
            'limit' => throw new AuthException('resend_limit_reached', 429),
            'cooldown' => throw new AuthException('resend_too_soon', 429),
            default => throw new AuthException('auth_challenge_expired', 410),
        };
    }

    /**
     * Ask the verifier for a challenge and persist its server state (encrypted) on the locked row.
     * The row is already locked and verified pending by the caller.
     *
     * @return array<string, mixed> client payload
     */
    private function issueChallenge(SecondFactorVerifier $verifier, User $user, AuthChallenge $challenge, bool $resend = false): array
    {
        $result = $verifier->challenge($user, $challenge);

        $encoded = json_encode($result->serverState, JSON_THROW_ON_ERROR);
        if (strlen($encoded) > (int) config('portak_auth.second_factor.max_state_bytes')) {
            throw new RuntimeException('Second-factor server state is too large.');
        }

        $challenge->forceFill([
            'verifier_state' => $result->serverState, // always an array, so NULL later means "missing" -> fail closed
            'last_sent_at' => now(),
            'resends' => $resend ? $challenge->resends + 1 : $challenge->resends,
        ])->save();

        return $result->payload;
    }

    /** @return array<string, mixed>|null null = missing, undecryptable or malformed */
    private function loadState(AuthChallenge $challenge): ?array
    {
        try {
            $state = $challenge->verifier_state;
        } catch (Throwable $e) {
            Log::error('Second-factor state could not be decrypted', ['exception' => $e::class]);

            return null;
        }

        return is_array($state) ? $state : null;
    }

    /**
     * Conditional forward transition: only a PENDING challenge can change, and server state is cleared
     * on every terminal state. Returns whether exactly one row moved.
     *
     * @param  array<string, mixed>  $extra
     */
    private function transition(string $id, string $to, array $extra = []): bool
    {
        return AuthChallenge::query()
            ->whereKey($id)
            ->where('state', AuthChallenge::STATE_PENDING)
            ->update(['state' => $to, 'verifier_state' => null, 'updated_at' => now()] + $extra) === 1;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function present(AuthChallenge $challenge, array $payload): array
    {
        return [
            'id' => $challenge->id,
            'expires_at' => $challenge->expires_at->toIso8601String(),
            'method' => $challenge->second_factor_method,
            'payload' => $payload,
        ];
    }
}
