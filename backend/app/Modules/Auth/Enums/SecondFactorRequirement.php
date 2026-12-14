<?php

declare(strict_types=1);

namespace App\Modules\Auth\Enums;

enum SecondFactorRequirement
{
    case NotRequired;
    case Required;
    /** Development-only bypass (local/testing). */
    case Bypassed;
    /** A second factor is required but no verifier can serve this user. */
    case Unavailable;
}
