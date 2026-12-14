<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Contracts\AuthEventRecorder;
use App\Modules\Auth\DTO\AuthResult;
use App\Modules\Auth\Enums\Assurance;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Enums\OtpResult;
use App\Modules\Auth\Enums\SecondFactorRequirement;
use App\Modules\Auth\Support\AuthException;
use App\Modules\Auth\Support\LoginIdentifier;
use Illuminate\Support\Facades\DB;

/**
 * Orchestrates OTP login (phone by default, or email). A token is issued only here or in SecondFactorService::complete(),
 * and only through TokenIssuer, after every required factor has succeeded.
 */
class AuthenticationService
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly AudienceEligibility $eligibility,
        private readonly SecondFactorPolicy $policy,
        private readonly SecondFactorService $secondFactor,
        private readonly TokenIssuer $tokens,
        private readonly AuthEventRecorder $events,
    ) {
    }

    public function verifyOtp(LoginIdentifier $identifier, string $code, Audience $audience, string $deviceName, ?string $ip): AuthResult
    {
        // TEMPORARY 02A limitation (config list), not a permanent restriction on other audiences.
        if (! $audience->isIssuable()) {
            throw new AuthException('audience_not_available_yet', 403);
        }

        // One transaction: lock + verify + consume the OTP and create the token / pending challenge.
        // If anything after consumption fails unexpectedly, the OTP is not consumed.
        $outcome = DB::transaction(function () use ($identifier, $code, $audience, $deviceName, $ip): array {
            $otp = $this->otp->consume($identifier, $code, $audience);

            if ($otp !== OtpResult::Ok) {
                return ['otp', $otp];
            }

            $user = $this->eligibility->userFor($identifier, $audience);
            if ($user === null) {
                return ['suspended']; // became ineligible after the code was requested; the code stays consumed
            }

            // Proves possession of the channel that was used, nothing else.
            $verifiedColumn = $identifier->isEmail() ? 'email_verified_at' : 'phone_verified_at';
            User::query()->whereKey($user->getKey())->whereNull($verifiedColumn)->update([$verifiedColumn => now()]);

            return match ($this->policy->requirementFor($user, $audience)) {
                SecondFactorRequirement::Unavailable => ['unavailable'], // fail closed: nothing issued
                SecondFactorRequirement::Required => ['challenge', $user, $this->secondFactor->start($user, $audience, $deviceName, $ip)],
                SecondFactorRequirement::Bypassed => ['token', $user, $this->tokens->issue($user, $audience, Assurance::Bypassed, $deviceName), Assurance::Bypassed],
                SecondFactorRequirement::NotRequired => ['token', $user, $this->tokens->issue($user, $audience, Assurance::NotRequired, $deviceName), Assurance::NotRequired],
            };
        });

        return $this->resolve($outcome, $identifier, $audience);
    }

    /** @param array<int, mixed> $outcome */
    private function resolve(array $outcome, LoginIdentifier $identifier, Audience $audience): AuthResult
    {
        $context = ['audience' => $audience->value] + $identifier->auditContext();

        switch ($outcome[0]) {
            case 'otp':
                $this->events->record('otp.failed', $context + ['outcome' => $outcome[1]->name]);

                throw match ($outcome[1]) {
                    OtpResult::Expired => new AuthException('otp_expired', 422),
                    OtpResult::Locked => new AuthException('too_many_attempts', 429),
                    default => new AuthException('otp_invalid', 422),
                };

            case 'suspended':
                $this->events->record('login.refused', $context + ['outcome' => 'account_suspended']);

                throw new AuthException('account_suspended', 403);

            case 'unavailable':
                $this->events->record('login.refused', $context + ['outcome' => 'second_factor_not_configured']);

                throw new AuthException('second_factor_not_configured', 403);

            case 'challenge':
                $this->events->record('second_factor.required', ['user_id' => $outcome[1]->getKey()] + $context);

                return AuthResult::secondFactorRequired($outcome[1], $outcome[2]);

            default: // token
                [, $user, $token, $assurance] = $outcome;
                $this->events->record($assurance === Assurance::Bypassed ? 'login.succeeded_second_factor_bypassed' : 'login.succeeded', [
                    'user_id' => $user->getKey(), 'audience' => $audience->value, 'assurance' => $assurance->value,
                ]);

                return AuthResult::authenticated($user, $token, $audience, $assurance);
        }
    }
}
