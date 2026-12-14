<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Contracts\SecondFactorVerifier;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Enums\SecondFactorRequirement;
use Illuminate\Contracts\Foundation\Application;

/**
 * Decides WHETHER a second factor is demanded. Separate from the verifier (HOW it is verified) so the
 * method can be chosen later without touching the login flow.
 *
 * PRODUCTION ENFORCEMENT POLICY IS OPEN (O17). This class holds only a conservative temporary default:
 * staff need a registered verifier; the development bypass works solely in local/testing.
 */
final class SecondFactorPolicy
{
    private const BYPASS_ENVIRONMENTS = ['local', 'testing'];

    public function __construct(private readonly Application $container)
    {
    }

    public function requirementFor(User $user, Audience $audience): SecondFactorRequirement
    {
        if ($audience !== Audience::StaffDashboard) {
            return SecondFactorRequirement::NotRequired;
        }

        if (config('portak_auth.second_factor.staff_mode') === 'disabled'
            && $this->container->environment(self::BYPASS_ENVIRONMENTS)) {
            return SecondFactorRequirement::Bypassed;
        }

        $verifier = $this->verifier();

        return ($verifier !== null && $verifier->isAvailableFor($user))
            ? SecondFactorRequirement::Required
            : SecondFactorRequirement::Unavailable;
    }

    public function verifier(): ?SecondFactorVerifier
    {
        return $this->container->bound(SecondFactorVerifier::class)
            ? $this->container->make(SecondFactorVerifier::class)
            : null;
    }
}
