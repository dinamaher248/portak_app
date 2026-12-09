<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Enums;

enum MembershipStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Revoked = 'revoked';
}
