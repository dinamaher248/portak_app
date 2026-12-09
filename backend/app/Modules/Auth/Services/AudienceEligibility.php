<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Support\LoginIdentifier;
use App\Modules\Organizations\Services\MembershipDirectory;

/**
 * Who may authenticate for which audience (Step 02B): an ACTIVE user with at least one LIVE membership whose
 * role is valid for the audience (and, for organisation audiences, whose organisation is active). The audience
 * must also be issuable (config, TEMPORARY limitation, D-07). Replaces the temporary 02A internal-staff flag.
 */
final class AudienceEligibility
{
    public function __construct(private readonly MembershipDirectory $directory)
    {
    }

    /** Call inside the issuing transaction: the user row is share-locked so suspensions/membership changes serialise with the login. */
    public function userFor(LoginIdentifier $identifier, Audience $audience): ?User
    {
        if (! $audience->isIssuable()) {
            return null;
        }

        $query = User::query()->where('status', 'active');
        $identifier->isEmail()
            ? $query->whereRaw('lower(email) = ?', [$identifier->value])
            : $query->where('phone', $identifier->value);
        $user = $query->sharedLock()->first();

        return ($user !== null && $this->isEligible($user, $audience)) ? $user : null;
    }

    public function isEligible(User $user, Audience $audience): bool
    {
        return $user->status === 'active' && $this->directory->isEligible($user, $audience);
    }
}
